<?php

namespace Drupal\fastcomments\Controller;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\KeyValueStore\KeyValueExpirableFactoryInterface;
use Drupal\Core\Mail\MailManagerInterface;
use Drupal\fastcomments\Service\FastCommentsCredentials;
use Drupal\user\EntityOwnerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Handles incoming webhooks from FastComments.
 */
class FastCommentsWebhookController extends ControllerBase {

  /**
   * Seconds after its creation that a comment still counts as new.
   *
   * Leaves room for deliveries retried after an outage.
   */
  protected const NEW_COMMENT_MAX_AGE = 86400;

  /**
   * Constructs a FastCommentsWebhookController.
   *
   * @param \Drupal\Core\Mail\MailManagerInterface $mailManager
   *   The mail manager.
   * @param \Psr\Log\LoggerInterface $logger
   *   The fastcomments logger channel.
   * @param \Drupal\fastcomments\Service\FastCommentsCredentials $credentials
   *   The credentials resolver.
   * @param \Drupal\Core\KeyValueStore\KeyValueExpirableFactoryInterface $keyValueExpirable
   *   The expirable key value factory.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   */
  public function __construct(
    protected MailManagerInterface $mailManager,
    protected LoggerInterface $logger,
    protected FastCommentsCredentials $credentials,
    protected KeyValueExpirableFactoryInterface $keyValueExpirable,
    protected TimeInterface $time,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('plugin.manager.mail'),
      $container->get('logger.channel.fastcomments'),
      $container->get('fastcomments.credentials'),
      $container->get('keyvalue.expirable'),
      $container->get('datetime.time'),
    );
  }

  /**
   * Handles incoming webhook requests from FastComments.
   */
  public function handleWebhook(Request $request): JsonResponse {
    $apiSecret = $this->credentials->getApiSecret();

    if ($apiSecret === '') {
      $this->logger->error('FastComments webhook received but API secret is not configured.');
      return new JsonResponse(['error' => 'Not configured'], 500);
    }

    // Verify HMAC signature.
    $timestamp = $request->headers->get('X-FastComments-Timestamp');
    $signature = $request->headers->get('X-FastComments-Signature');

    if (empty($timestamp) || empty($signature)) {
      return new JsonResponse(['error' => 'Missing signature'], 403);
    }

    $body = $request->getContent();
    $expected = 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $body, $apiSecret);

    if (!hash_equals($expected, $signature)) {
      $this->logger->warning('FastComments webhook signature verification failed.');
      return new JsonResponse(['error' => 'Invalid signature'], 403);
    }

    // No email on comment deletion.
    if ($request->getMethod() === 'DELETE') {
      return new JsonResponse(['status' => 'ok']);
    }

    $payload = json_decode($body, TRUE);
    if (!is_array($payload) || empty($payload['urlId']) || !is_string($payload['urlId'])) {
      return new JsonResponse(['error' => 'Invalid payload'], 400);
    }

    if (!$this->config('fastcomments.settings')->get('email_notifications')) {
      return new JsonResponse(['status' => 'ok']);
    }

    // Only 'drupal-{entityType}-{entityId}' identifiers map to an entity.
    $parts = explode('-', $payload['urlId'], 3);
    if (count($parts) !== 3 || $parts[0] !== 'drupal') {
      return new JsonResponse(['status' => 'ok']);
    }

    [, $entityType, $entityId] = $parts;
    if (!$this->entityTypeManager()->hasDefinition($entityType)) {
      return new JsonResponse(['status' => 'ok']);
    }

    $entity = $this->entityTypeManager()->getStorage($entityType)->load($entityId);
    if (!$entity instanceof EntityOwnerInterface) {
      return new JsonResponse(['status' => 'ok']);
    }

    $owner = $entity->getOwner();
    if ($owner === NULL) {
      return new JsonResponse(['status' => 'ok']);
    }

    $email = $owner->getEmail();
    if (empty($email)) {
      return new JsonResponse(['status' => 'ok']);
    }

    if (!$this->claimNotification($payload)) {
      return new JsonResponse(['status' => 'ok']);
    }

    $params = [
      'entity_title' => $entity->label(),
      // commenterName and commentHTML are sanitized by FastComments.
      'commenter_name' => $payload['commenterName'] ?? 'Someone',
      'comment_text' => $payload['commentHTML'] ?? '',
      'entity_url' => $entity->hasLinkTemplate('canonical') ? $entity->toUrl('canonical', ['absolute' => TRUE])->toString() : '',
    ];

    $this->mailManager->mail('fastcomments', 'new_comment', $email, $owner->getPreferredLangcode(), $params);

    return new JsonResponse(['status' => 'ok']);
  }

  /**
   * Claims the one notification a comment gets.
   *
   * Created, updated and deleted webhooks can share a method and a body shape,
   * and votes count as updates. So only a recent comment that has not been
   * notified yet counts as new.
   *
   * @param array<string, mixed> $payload
   *   The webhook payload.
   *
   * @return bool
   *   TRUE if the caller should notify.
   */
  protected function claimNotification(array $payload): bool {
    $id = $payload['id'] ?? NULL;
    $date = $payload['date'] ?? NULL;
    if (!is_string($id) || $id === '' || !is_string($date)) {
      return FALSE;
    }
    $created = strtotime($date);
    if ($created === FALSE || $created < $this->time->getRequestTime() - self::NEW_COMMENT_MAX_AGE) {
      return FALSE;
    }
    // Remembered for longer than a comment counts as new.
    return $this->keyValueExpirable->get('fastcomments.notified')
      ->setWithExpireIfNotExists($id, TRUE, 2 * self::NEW_COMMENT_MAX_AGE);
  }

}
