/* ============================================================
   functions/api/send.js — Cloudflare Pages Function
   ------------------------------------------------------------
   Доступна по адресу /api/send (имя файла = маршрут).
   Токен бота и chat_id НЕ в коде и НЕ в браузере — они берутся
   из переменных окружения Cloudflare (Settings → Environment
   variables): BOT_TOKEN и CHAT_ID. Это безопасно.
   ============================================================ */

export async function onRequestPost({ request, env }) {
  const json = (data, status = 200) =>
    new Response(JSON.stringify(data), {
      status,
      headers: { 'Content-Type': 'application/json; charset=utf-8' },
    });

  // Разбор тела запроса
  let body;
  try {
    body = await request.json();
  } catch {
    return json({ ok: false, error: 'Bad request' }, 400);
  }

  const message = (body.message || '').toString().trim();
  const contact = (body.contact || '').toString().trim();
  const hp      = (body.website || '').toString().trim();

  // Honeypot: заполнено только ботами → молча выходим
  if (hp) return json({ ok: true });

  // Валидация
  if (!message || !contact) return json({ ok: false, error: 'Заполните оба поля' }, 400);
  if (message.length > 2000 || contact.length > 200)
    return json({ ok: false, error: 'Слишком длинный текст' }, 400);

  // Экранирование HTML (parse_mode=HTML)
  const esc = (s) => s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

  const text =
    `🔔 <b>Новая заявка с сайта!</b>\n\n` +
    `📋 <b>Запрос:</b>\n${esc(message)}\n\n` +
    `📞 <b>Контакт:</b> ${esc(contact)}`;

  // Отправка в Telegram (токен из переменных окружения)
  const tgUrl = `https://api.telegram.org/bot${env.BOT_TOKEN}/sendMessage`;
  let resp;
  try {
    resp = await fetch(tgUrl, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ chat_id: env.CHAT_ID, text, parse_mode: 'HTML' }),
    });
  } catch {
    return json({ ok: false, error: 'Network error' }, 502);
  }

  if (resp.ok) return json({ ok: true });
  return json({ ok: false, error: 'Ошибка отправки в Telegram' }, 502);
}

/* Любой не-POST запрос к /api/send */
export async function onRequest({ request }) {
  if (request.method === 'POST') return; // обработается onRequestPost
  return new Response(JSON.stringify({ ok: false, error: 'Method not allowed' }), {
    status: 405,
    headers: { 'Content-Type': 'application/json; charset=utf-8' },
  });
}
