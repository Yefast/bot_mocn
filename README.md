# Direct Claude AI Telegram Bot (`bot_mocn`)

بوت تيليجرام للتواصل المباشر مع **Claude (`OpenRouter`)** بدون وسيط:
- استقبال النصوص والصور ولقطات الشاشة (`Vision`).
- ذاكرة محادثة متصلة لكل مستخدم.
- توليد ملفات HTML للموشن جرافيك والبوسترات وإرسالها مباشرةً في تيليجرام (`sendDocument`).

## التشغيل على السيرفر (24/7)

```bash
git clone https://github.com/Yefast/bot_mocn.git
cd bot_mocn
cp .env.example .env
# عدّل .env وأضف TELEGRAM_BOT_TOKEN و OPENROUTER_API_KEY
```

### الخيار 1: تشغيل مستمر على VPS (`CLI Polling`)
```bash
php poll.php
```
*(يُفضّل تشغيله داخل `tmux` أو `screen` أو `systemd`)*

### الخيار 2: عبر Webhook (استضافة HTTPS)
1. وجّه الدومين إلى مجلد المشروع.
2. فعّل الـ Webhook مرة واحدة:
```bash
curl "https://api.telegram.org/bot<TELEGRAM_BOT_TOKEN>/setWebhook?url=https://your-domain.com/webhook.php"
```
