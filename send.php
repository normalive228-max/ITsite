<?php
/* ============================================================
   send.php — серверный посредник для отправки заявок в Telegram
   ------------------------------------------------------------
   Токен бота хранится ТОЛЬКО здесь, на сервере, и никогда
   не попадает в браузер. Положите этот файл рядом с index.html.
   Требуется PHP с расширением cURL (есть почти везде).
   ============================================================ */

header('Content-Type: application/json; charset=utf-8');

/* Принимаем только POST */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

/* ───── ВСТАВЬТЕ СВОИ ДАННЫЕ (остаются на сервере) ───── */
$BOT_TOKEN = 'ВАШ_ТОКЕН_БОТА';   // токен от @BotFather
$CHAT_ID   = 'ВАШ_ID_ЧАТА';      // ваш числовой chat_id
/* ────────────────────────────────────────────────────── */

/* Читаем JSON-тело запроса */
$raw   = file_get_contents('php://input');
$input = json_decode($raw, true);
if (!is_array($input)) { $input = []; }

$message = trim($input['message'] ?? '');
$contact = trim($input['contact'] ?? '');
$hp      = trim($input['website'] ?? '');   // honeypot (см. ниже)

/* Honeypot: реальный пользователь это поле не видит и не заполняет.
   Если оно заполнено — это бот. Делаем вид, что всё ок, и выходим. */
if ($hp !== '') {
    echo json_encode(['ok' => true]);
    exit;
}

/* Валидация */
if ($message === '' || $contact === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Заполните оба поля']);
    exit;
}
if (mb_strlen($message) > 2000 || mb_strlen($contact) > 200) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Слишком длинный текст']);
    exit;
}

/* Простой лимит частоты по IP (1 заявка в 20 секунд) — защита от спама */
$ip   = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
$lock = sys_get_temp_dir() . '/tg_' . md5($ip);
if (file_exists($lock) && (time() - filemtime($lock)) < 20) {
    http_response_code(429);
    echo json_encode(['ok' => false, 'error' => 'Слишком часто, попробуйте позже']);
    exit;
}
@touch($lock);

/* Экранируем HTML для Telegram (parse_mode=HTML) */
function esc($s) { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

$text = "🔔 <b>Новая заявка с сайта!</b>\n\n"
      . "📋 <b>Запрос:</b>\n" . esc($message) . "\n\n"
      . "📞 <b>Контакт:</b> " . esc($contact);

/* Отправляем в Telegram */
$url = "https://api.telegram.org/bot{$BOT_TOKEN}/sendMessage";
$ch  = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => http_build_query([
        'chat_id'    => $CHAT_ID,
        'text'       => $text,
        'parse_mode' => 'HTML',
    ]),
    CURLOPT_TIMEOUT        => 10,
]);
$resp     = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$err      = curl_error($ch);
curl_close($ch);

if ($httpCode === 200) {
    echo json_encode(['ok' => true]);
} else {
    http_response_code(502);
    echo json_encode(['ok' => false, 'error' => 'Ошибка отправки в Telegram']);
}
