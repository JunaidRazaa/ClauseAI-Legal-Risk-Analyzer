# ClauseAI_Bot — Intelligent Legal Contract Analysis & Telegram AI Assistant

This is the complete, isolated **ClauseAI + Telegram Assistant Bot** edition designed to run side-by-side with your original ClauseAI deployment without port or database conflicts.

---

## Architecture (5 Docker Containers)
1. **`clauseai_bot_app` (`http://localhost:8002`)** — PHP 8.3 / Apache + Laravel 11 Web Dashboard (with container-backed `vendor` volume and pre-cached config/routes/views for fast page loads).
2. **`clauseai_telegram_bot` (`http://localhost:8090/health`)** — Python 3.12 + FastAPI Telegram Bot Agent grounded in your live MySQL contract database and Gemini / OpenAI API.
3. **`clauseai_bot_scheduler`** — Automated daily renewal & notice-window scanner (`php artisan schedule:work`).
4. **`clauseai_bot_mysql` (`localhost:3308`)** — MySQL 8.0 database (`clauseai_bot_db`) shared by Laravel and the Telegram Bot.
5. **`clauseai_bot_phpmyadmin` (`http://localhost:8082`)** — Database administration UI.

---

## Step-by-Step Setup & Launch

### 1. Extract & Configure `.env`
Extract `ClauseAI_Bot_Complete.zip` (e.g., to `G:\ClauseAI_Bot`), then copy `.env.example` to `.env`:
```powershell
cd G:\ClauseAI_Bot
copy .env.example .env
```

### 2. Create Your Telegram Bot (2 Minutes)
1. Open Telegram and search for **`@BotFather`**.
2. Send `/newbot`, choose a name (e.g., `ClauseAI Legal Assistant`) and username (e.g., `clauseai_junaid_bot`).
3. Copy the **HTTP API Token** and paste it into `.env`:
   ```env
   TELEGRAM_BOT_TOKEN=123456789:AAHxxxxxxxxxxxxxxxxxxxxxxxx
   ```
4. *(Optional)* Add your Gemini or OpenAI API key in `.env`:
   ```env
   AI_PROVIDER=gemini
   GEMINI_API_KEY=AIzaSy...
   ```

### 3. Build & Start All Containers
```powershell
docker compose up -d --build
```

### 4. Authorize Your Telegram Chat ID
1. Open your new bot in Telegram and send **`/id`**.
2. The bot will reply with your numeric Chat ID (e.g., `987654321`).
3. Paste that ID into `.env`:
   ```env
   TELEGRAM_ALLOWED_CHAT_ID=987654321
   ```
4. Restart the bot container to apply authorization:
   ```powershell
   docker compose restart telegram-bot
   ```

---

## Telegram Bot Commands
- `/contracts` — List all contracts with risk scores and statuses
- `/highrisk` — View all High-Risk flagged clauses with plain-language summaries
- `/renewals` — View upcoming and overdue renewal/notice deadlines
- `/signatures` — View e-signature envelope statuses
- `/ai <your question>` — Ask Gemini / OpenAI any question grounded in your live contracts (e.g., `/ai Analyze our highest risk contract and what we should negotiate first`)
- `/id` — Display your Telegram Chat ID

## Health Check URLs (For Viva / Evidence)
- **Web Dashboard:** `http://localhost:8002` (`admin@clauseai.test` / `password`)
- **Laravel Backend Health:** `http://localhost:8002/api/health`
- **Telegram Bot Health:** `http://localhost:8090/health`
- **phpMyAdmin:** `http://localhost:8082`
