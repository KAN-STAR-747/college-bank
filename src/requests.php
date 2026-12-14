<?php
declare(strict_types=1);

/** Заявки связывают отправителя с автором публикации. */

const REQUEST_MESSAGE_MIN = 10;
const REQUEST_MESSAGE_MAX = 500;
const REQUEST_STATUS_LABELS = [
    'pending' => 'Ожидает решения',
    'accepted' => 'Принята',
    'rejected' => 'Отклонена',
    'cancelled' => 'Отменена отправителем',
];

function request_status_label(string $status): string
{
    return REQUEST_STATUS_LABELS[$status] ?? 'Неизвестный статус';
}

function normalize_request_message(mixed $message): string
{
    return is_string($message) ? trim(str_replace("\r\n", "\n", $message)) : '';
}

function validate_request_message(string $message): array
{
    $length = mb_strlen($message);
    if ($message === '') {
        return ['message' => 'Напишите сообщение автору публикации.'];
    }
    if ($length < REQUEST_MESSAGE_MIN || $length > REQUEST_MESSAGE_MAX) {
        return ['message' => 'Сообщение должно содержать от ' . REQUEST_MESSAGE_MIN . ' до ' . REQUEST_MESSAGE_MAX . ' символов.'];
    }
    return [];
}

function find_request_for_offer_sender(int $offerId, int $senderId): ?array
{
    $stmt = db()->prepare('SELECT id, status FROM requests WHERE offer_id = :offer_id AND sender_id = :sender_id');
    $stmt->execute([':offer_id' => $offerId, ':sender_id' => $senderId]);
    $request = $stmt->fetch();
    return $request === false ? null : $request;
}

/** receiver_id всегда читается из публикации, а не принимается из формы. */
function create_request(int $offerId, int $senderId, int $receiverId, string $message): bool
{
    $stmt = db()->prepare(
        "INSERT INTO requests (offer_id, sender_id, receiver_id, message, status, created_at, updated_at)
         VALUES (:offer_id, :sender_id, :receiver_id, :message, 'pending',
                 datetime('now', 'localtime'), datetime('now', 'localtime'))"
    );
    try {
        $stmt->execute([
            ':offer_id' => $offerId,
            ':sender_id' => $senderId,
            ':receiver_id' => $receiverId,
            ':message' => $message,
        ]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000' && find_request_for_offer_sender($offerId, $senderId) !== null) {
            return false;
        }
        throw $e;
    }
    return true;
}

function list_incoming_requests(int $receiverId): array
{
    $stmt = db()->prepare(
        'SELECT r.id, r.offer_id, r.sender_id, r.receiver_id, r.message, r.status, r.created_at, r.updated_at,
                o.title AS offer_title, o.type AS offer_type, c.name AS category_name, u.name AS sender_name
         FROM requests r
         JOIN offers o ON o.id = r.offer_id
         JOIN categories c ON c.id = o.category_id
         JOIN users u ON u.id = r.sender_id
         WHERE r.receiver_id = :receiver_id
         ORDER BY r.created_at DESC, r.id DESC'
    );
    $stmt->execute([':receiver_id' => $receiverId]);
    return $stmt->fetchAll();
}

function list_outgoing_requests(int $senderId): array
{
    $stmt = db()->prepare(
        'SELECT r.id, r.offer_id, r.sender_id, r.receiver_id, r.message, r.status, r.created_at, r.updated_at,
                o.title AS offer_title, o.type AS offer_type, c.name AS category_name, u.name AS receiver_name
         FROM requests r
         JOIN offers o ON o.id = r.offer_id
         JOIN categories c ON c.id = o.category_id
         JOIN users u ON u.id = r.receiver_id
         WHERE r.sender_id = :sender_id
         ORDER BY r.created_at DESC, r.id DESC'
    );
    $stmt->execute([':sender_id' => $senderId]);
    return $stmt->fetchAll();
}

function find_request_by_id(int $id): ?array
{
    $stmt = db()->prepare('SELECT id, sender_id, receiver_id, status FROM requests WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $request = $stmt->fetch();
    return $request === false ? null : $request;
}

/** UPDATE проверяет одновременно роль пользователя и исходный статус. */
function update_request_status_for_receiver(int $requestId, int $receiverId, string $status): bool
{
    if (!in_array($status, ['accepted', 'rejected'], true)) {
        return false;
    }
    $stmt = db()->prepare(
        "UPDATE requests SET status = :status, updated_at = datetime('now', 'localtime')
         WHERE id = :id AND receiver_id = :receiver_id AND status = 'pending'"
    );
    $stmt->execute([':status' => $status, ':id' => $requestId, ':receiver_id' => $receiverId]);
    return $stmt->rowCount() === 1;
}

function cancel_request_for_sender(int $requestId, int $senderId): bool
{
    $stmt = db()->prepare(
        "UPDATE requests SET status = 'cancelled', updated_at = datetime('now', 'localtime')
         WHERE id = :id AND sender_id = :sender_id AND status = 'pending'"
    );
    $stmt->execute([':id' => $requestId, ':sender_id' => $senderId]);
    return $stmt->rowCount() === 1;
}
