import asyncio
import json
import logging
import os
import re
import uuid
from contextlib import asynccontextmanager
from datetime import datetime
import httpx
import pymysql
from fastapi import FastAPI
from db import (
    check_db_health,
    days_until,
    fetch_portfolio_snapshot,
    get_connection,
    log_bot_audit,
)
from ai_advisor import ask_contract_ai

logging.basicConfig(level=logging.INFO, format="%(asctime)s [ClauseAI-Bot] %(levelname)s: %(message)s")
logger = logging.getLogger("clauseai_bot")

BOT_TOKEN = os.getenv("TELEGRAM_BOT_TOKEN", "").strip()
ALLOWED_CHAT_ID = os.getenv("TELEGRAM_ALLOWED_CHAT_ID", "").strip()
POLL_INTERVAL = float(os.getenv("TELEGRAM_POLL_INTERVAL", "2"))
PROACTIVE_ALERTS = os.getenv("TELEGRAM_PROACTIVE_ALERTS", "true").lower() == "true"
CONTRACTS_STORAGE_DIR = "/var/www/html/storage/app/contracts"

bot_state = {
    "polling_active": False,
    "token_configured": bool(BOT_TOKEN),
    "allowed_chat_configured": bool(ALLOWED_CHAT_ID),
    "last_update_id": 0,
    "messages_processed": 0,
    "proactive_alert_sent": False,
}


def format_contracts_reply(snapshot: dict) -> str:
    contracts = snapshot["contracts"]
    if not contracts:
        return "No contracts found in ClauseAI repository."
    lines = [f"ClauseAI Contract Portfolio ({len(contracts)}):"]
    for c in contracts:
        lines.append(
            f"\n• {c['title']}\n"
            f"  Counterparty: {c['counterparty_name']}\n"
            f"  Risk: {c['overall_risk_level'] or 'Pending'} ({c['overall_risk_score']}/100) | Status: {c['status']}"
        )
    return "\n".join(lines)


def format_highrisk_reply(snapshot: dict) -> str:
    high_clauses = [cl for cl in snapshot["clauses"] if cl["risk_level"] == "High"]
    if not high_clauses:
        return "No High-Risk clauses currently flagged across your contracts."
    lines = [f"High-Risk Flagged Clauses ({len(high_clauses)}):"]
    for cl in high_clauses[:8]:
        lines.append(
            f"\n• {cl['contract_title']} — {cl['clause_number']} ({cl['clause_title']})\n"
            f"  Score: {cl['risk_score']}/100 | Category: {cl['category']}\n"
            f"  Meaning: {cl['plain_language_summary']}"
        )
    return "\n".join(lines)


def format_renewals_reply(snapshot: dict) -> str:
    active = [o for o in snapshot["obligations"] if o["status"] != "completed"]
    if not active:
        return "All contract obligations and renewals are completed!"
    lines = [f"Upcoming & Overdue Obligations ({len(active)}):"]
    for ob in active[:8]:
        d = days_until(ob["due_date"])
        badge = f"OVERDUE ({abs(d)}d ago)" if d < 0 else f"In {d} days"
        lines.append(
            f"\n• {ob['title']} [{ob['obligation_type']}]\n"
            f"  Contract: {ob['contract_title']}\n"
            f"  Due: {ob['due_date']} — {badge}"
        )
    return "\n".join(lines)


def format_signatures_reply(snapshot: dict) -> str:
    sigs = snapshot["signatures"]
    if not sigs:
        return "No e-signature envelopes dispatched yet."
    lines = [f"Digital Signature Envelopes ({len(sigs)}):"]
    for s in sigs[:6]:
        lines.append(
            f"\n• {s['contract_title']}\n"
            f"  Signer: {s['signer_name']} ({s['signer_email']})\n"
            f"  Status: {s['status'].upper()} | Envelope: {s['envelope_id']}"
        )
    return "\n".join(lines)


async def send_telegram_message(client: httpx.AsyncClient, chat_id: str, text: str):
    if not BOT_TOKEN:
        return
    url = f"https://api.telegram.org/bot{BOT_TOKEN}/sendMessage"
    chunks = [text[i : i + 3900] for i in range(0, len(text), 3900)] or [text]
    for chunk in chunks:
        try:
            await client.post(url, json={"chat_id": chat_id, "text": chunk})
        except Exception as exc:
            logger.error("Failed to send Telegram message: %s", exc)


def parse_caption_metadata(caption: str, filename: str) -> dict:
    base_name = re.sub(r"\.[^.]+$", "", filename).replace("_", " ").replace("-", " ").strip()
    clean_caption = (caption or "").strip()

    contract_type = "Other"
    for ctype in ["NDA", "Service Agreement", "Employment", "Lease", "Vendor"]:
        if re.search(rf"\b{re.escape(ctype)}\b", clean_caption, re.IGNORECASE) or re.search(
            rf"\b{re.escape(ctype)}\b", base_name, re.IGNORECASE
        ):
            contract_type = ctype
            break

    counterparty = "Telegram Counterparty"
    title = clean_caption or base_name or "Telegram Uploaded Contract"

    if "|" in clean_caption:
        parts = [p.strip() for p in clean_caption.split("|", 1)]
        if parts[0]:
            title = parts[0]
        if len(parts) > 1 and parts[1]:
            counterparty = parts[1]
    elif " with " in clean_caption.lower():
        parts = re.split(r"\s+with\s+", clean_caption, maxsplit=1, flags=re.IGNORECASE)
        if parts[0].strip():
            title = parts[0].strip()
        if len(parts) > 1 and parts[1].strip():
            counterparty = parts[1].strip()

    return {
        "title": title[:255],
        "counterparty_name": counterparty[:255],
        "contract_type": contract_type,
    }


def extract_text_fallback(abs_path: str, ext: str) -> str:
    if ext == "txt":
        with open(abs_path, "r", encoding="utf-8", errors="ignore") as f:
            return f.read().strip()
    if ext == "docx":
        import zipfile
        import xml.etree.ElementTree as ET

        with zipfile.ZipFile(abs_path) as zf:
            xml_data = zf.read("word/document.xml")
        root = ET.fromstring(xml_data)
        texts = [elem.text for elem in root.iter() if elem.tag.endswith("}t") and elem.text]
        return "\n".join(texts).strip()
    if ext == "pdf":
        with open(abs_path, "rb") as f:
            raw = f.read().decode("latin-1", errors="ignore")
        readable = re.findall(r"[A-Za-z0-9 ,.;:()\-/'\"&]{20,}", raw)
        return "\n".join(readable).strip()
    return ""


async def extract_contract_text(abs_path: str, ext: str) -> str:
    php_snippet = (
        f"$parser = app(\\App\\Services\\DocumentParserService::class); "
        f"echo base64_encode($parser->extractText({json.dumps(abs_path)}, {json.dumps(ext)}));"
    )
    proc = await asyncio.create_subprocess_exec(
        "php",
        "-r",
        f"require '/var/www/html/vendor/autoload.php'; $app = require '/var/www/html/bootstrap/app.php'; $app->make(\\Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); {php_snippet}",
        stdout=asyncio.subprocess.PIPE,
        stderr=asyncio.subprocess.PIPE,
    )
    stdout, stderr = await proc.communicate()
    if proc.returncode == 0 and stdout.strip():
        try:
            import base64

            decoded = base64.b64decode(stdout.strip()).decode("utf-8", errors="ignore").strip()
            if decoded:
                return decoded
        except Exception:
            pass

    fallback = extract_text_fallback(abs_path, ext)
    if not fallback:
        err_msg = stderr.decode("utf-8", errors="ignore").strip()
        raise RuntimeError(err_msg or f"Could not extract readable text from .{ext} document.")
    return fallback


def insert_uploaded_contract(meta: dict, rel_path: str, ext: str, raw_text: str) -> int:
    now_str = datetime.utcnow().strftime("%Y-%m-%d %H:%M:%S")
    conn = get_connection()
    try:
        with conn.cursor() as cur:
            cur.execute("SELECT id FROM users ORDER BY id ASC LIMIT 1")
            user_row = cur.fetchone()
            user_id = user_row["id"] if user_row else None

            cur.execute(
                """
                INSERT INTO contracts (
                    user_id, title, counterparty_name, contract_type,
                    file_path, file_type, raw_text, status, created_at, updated_at
                )
                VALUES (%s, %s, %s, %s, %s, %s, %s, 'uploaded', %s, %s)
                """,
                (
                    user_id,
                    meta["title"],
                    meta["counterparty_name"],
                    meta["contract_type"],
                    rel_path,
                    ext,
                    raw_text,
                    now_str,
                    now_str,
                ),
            )
            contract_id = cur.lastrowid

            cur.execute(
                """
                INSERT INTO audit_logs (contract_id, user_id, action, description, ip_address, metadata, created_at)
                VALUES (%s, %s, 'CONTRACT_UPLOADED', %s, 'telegram-bot', %s, %s)
                """,
                (
                    contract_id,
                    user_id,
                    f"Uploaded {ext.upper()} contract '{meta['title']}' via Telegram bot.",
                    json.dumps({"source": "telegram", "file_type": ext}),
                    now_str,
                ),
            )
        return int(contract_id)
    finally:
        conn.close()


async def run_laravel_contract_analysis(contract_id: int):
    php_code = (
        f"$contract = \\App\\Models\\Contract::findOrFail({contract_id}); "
        f"\\App\\Jobs\\AnalyzeContractJob::dispatchSync($contract, $contract->user_id);"
    )
    proc = await asyncio.create_subprocess_exec(
        "php",
        "-r",
        f"require '/var/www/html/vendor/autoload.php'; $app = require '/var/www/html/bootstrap/app.php'; $app->make(\\Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); {php_code}",
        stdout=asyncio.subprocess.PIPE,
        stderr=asyncio.subprocess.PIPE,
    )
    stdout, stderr = await proc.communicate()
    if proc.returncode != 0:
        raise RuntimeError(stderr.decode("utf-8", errors="ignore").strip() or "Laravel AI analysis failed.")


def fetch_contract_analysis_summary(contract_id: int) -> dict | None:
    conn = get_connection()
    try:
        with conn.cursor() as cur:
            cur.execute(
                """
                SELECT id, title, counterparty_name, contract_type,
                       overall_risk_score, overall_risk_level, executive_summary, status
                FROM contracts WHERE id = %s
                """,
                (contract_id,),
            )
            contract = cur.fetchone()
            if not contract:
                return None

            cur.execute(
                """
                SELECT clause_number, clause_title, risk_level, risk_score, plain_language_summary
                FROM contract_clauses
                WHERE contract_id = %s AND risk_level = 'High'
                ORDER BY risk_score DESC
                """,
                (contract_id,),
            )
            high_clauses = cur.fetchall()
            return {"contract": contract, "high_clauses": high_clauses}
    finally:
        conn.close()


async def handle_document_message(client: httpx.AsyncClient, message: dict, chat_id: str):
    doc = message.get("document")
    if not doc:
        return

    file_name = doc.get("file_name") or "contract.pdf"
    ext = os.path.splitext(file_name)[1].lstrip(".").lower()
    if ext not in ("pdf", "docx", "txt"):
        await send_telegram_message(
            client,
            chat_id,
            f"Unsupported file format (.{ext or 'unknown'}). Please send a .pdf, .docx, or .txt contract file.",
        )
        return

    file_id = doc.get("file_id")
    caption = message.get("caption") or ""
    await send_telegram_message(
        client,
        chat_id,
        f"Received '{file_name}'. Extracting text, saving to ClauseAI, and running risk analysis...",
    )

    try:
        async with httpx.AsyncClient(timeout=60.0) as dl_client:
            meta_resp = await dl_client.get(
                f"https://api.telegram.org/bot{BOT_TOKEN}/getFile",
                params={"file_id": file_id},
            )
            meta_json = meta_resp.json()
            if not meta_json.get("ok"):
                raise RuntimeException(f"Telegram getFile failed: {meta_json}")

            tg_file_path = meta_json["result"]["file_path"]
            file_resp = await dl_client.get(
                f"https://api.telegram.org/file/bot{BOT_TOKEN}/{tg_file_path}"
            )
            file_resp.raise_for_status()

        os.makedirs(CONTRACTS_STORAGE_DIR, exist_ok=True)
        stored_name = f"{uuid.uuid4()}.{ext}"
        abs_path = os.path.join(CONTRACTS_STORAGE_DIR, stored_name)
        rel_path = f"contracts/{stored_name}"

        with open(abs_path, "wb") as f:
            f.write(file_resp.content)

        parse_ext = "docx" if ext == "docx" else ("txt" if ext == "txt" else "pdf")
        if parse_ext == "txt":
            with open(abs_path, "r", encoding="utf-8", errors="ignore") as f:
                raw_text = f.read().strip()
        else:
            raw_text = await extract_contract_text(abs_path, parse_ext)

        if not raw_text:
            raise RuntimeException("Extracted contract text is empty.")

        meta = parse_caption_metadata(caption, file_name)
        contract_id = insert_uploaded_contract(meta, rel_path, parse_ext, raw_text)
        await run_laravel_contract_analysis(contract_id)

        summary_data = fetch_contract_analysis_summary(contract_id)
        if summary_data and summary_data["contract"]["status"] == "analyzed":
            c = summary_data["contract"]
            highs = summary_data["high_clauses"]
            lines = [
                f"Contract Uploaded & Analyzed (#{c['id']}):",
                f"• Title: {c['title']}",
                f"• Counterparty: {c['counterparty_name']} [{c['contract_type']}]",
                f"• Risk Score: {c['overall_risk_score']}/100 ({c['overall_risk_level']})",
                f"• High-Risk Clauses: {len(highs)}",
            ]
            if c.get("executive_summary"):
                lines.append(f"• Summary: {str(c['executive_summary'])[:350]}")
            for cl in highs[:3]:
                lines.append(f"  - {cl['clause_number']} ({cl['clause_title']}): {cl['plain_language_summary']}")
            lines.append("\nView full details on Web Dashboard: http://localhost:8002/contracts/" + str(c["id"]))
            reply = "\n".join(lines)
        else:
            reply = f"Contract #{contract_id} ('{meta['title']}') uploaded to ClauseAI."

        bot_state["messages_processed"] += 1
        await send_telegram_message(client, chat_id, reply)
    except Exception as exc:
        logger.error("Telegram document upload failed: %s", exc)
        await send_telegram_message(client, chat_id, f"Upload/analysis failed: {exc}")


async def handle_incoming_message(client: httpx.AsyncClient, message: dict):
    chat_id = str(message.get("chat", {}).get("id", ""))
    text = (message.get("text") or "").strip()
    has_doc = bool(message.get("document"))
    if not chat_id or (not text and not has_doc):
        return

    if text.lower().startswith("/id"):
        await send_telegram_message(
            client,
            chat_id,
            f"Your Telegram Chat ID is: {chat_id}\n"
            f"Add TELEGRAM_ALLOWED_CHAT_ID={chat_id} to your .env file to authorize this chat.",
        )
        return

    if ALLOWED_CHAT_ID and chat_id != ALLOWED_CHAT_ID:
        logger.warning("Blocked unauthorized Telegram chat_id=%s", chat_id)
        await send_telegram_message(
            client,
            chat_id,
            "Unauthorized chat. Your Chat ID is not configured in TELEGRAM_ALLOWED_CHAT_ID.",
        )
        return

    if has_doc:
        await handle_document_message(client, message, chat_id)
        return

    snapshot = fetch_portfolio_snapshot()
    cmd = text.split()[0].lower()

    if cmd in ("/start", "/help"):
        reply = (
            "Hi! I am the ClauseAI Legal Assistant Bot.\n"
            "Send a .pdf, .docx, or .txt contract file (optional caption: Title | Counterparty) to upload & analyze it automatically.\n\n"
            "Available Commands:\n"
            "/contracts — View all analyzed contracts & risk scores\n"
            "/highrisk — Inspect High-Risk flagged clauses\n"
            "/renewals — Check upcoming & overdue renewal windows\n"
            "/signatures — Check e-signature envelope statuses\n"
            "/ai <question> — Ask Gemini / OpenAI grounded in your contracts\n"
            "/id — Show your Telegram Chat ID"
        )
    elif cmd == "/contracts":
        reply = format_contracts_reply(snapshot)
    elif cmd == "/highrisk":
        reply = format_highrisk_reply(snapshot)
    elif cmd == "/renewals":
        reply = format_renewals_reply(snapshot)
    elif cmd == "/signatures":
        reply = format_signatures_reply(snapshot)
    elif cmd == "/ai":
        prompt = text[3:].strip() or "Analyze our contract portfolio risks and urgent renewal priorities."
        reply = await ask_contract_ai(prompt, snapshot)
        log_bot_audit("TELEGRAM_AI_QUERY", f"Telegram /ai query answered: {prompt[:120]}")
    else:
        reply = await ask_contract_ai(text, snapshot)
        log_bot_audit("TELEGRAM_BOT_QUERY", f"Telegram question answered: {text[:120]}")

    bot_state["messages_processed"] += 1
    await send_telegram_message(client, chat_id, reply)


async def send_startup_proactive_alert(client: httpx.AsyncClient):
    if not (BOT_TOKEN and ALLOWED_CHAT_ID and PROACTIVE_ALERTS):
        return
    try:
        snapshot = fetch_portfolio_snapshot()
        urgent = [o for o in snapshot["obligations"] if o["status"] != "completed" and days_until(o["due_date"]) <= 30]
        if not urgent:
            return
        lines = ["[ClauseAI Proactive Alert] Urgent Contract Obligations:"]
        for ob in urgent:
            d = days_until(ob["due_date"])
            tag = f"OVERDUE by {abs(d)}d" if d < 0 else f"Due in {d}d"
            lines.append(f"• {ob['contract_title']}: {ob['title']} ({tag})")
        await send_telegram_message(client, ALLOWED_CHAT_ID, "\n".join(lines))
        bot_state["proactive_alert_sent"] = True
        log_bot_audit("TELEGRAM_PROACTIVE_ALERT", f"Dispatched {len(urgent)} proactive obligation alert(s) to Telegram.")
    except Exception as exc:
        logger.warning("Proactive startup alert skipped: %s", exc)


async def telegram_polling_loop():
    if not BOT_TOKEN:
        logger.info("TELEGRAM_BOT_TOKEN is empty; Telegram polling idle until token is set in .env.")
        return

    bot_state["polling_active"] = True
    offset = 0
    startup_notified = False

    async with httpx.AsyncClient(timeout=35.0) as client:
        while True:
            try:
                if not startup_notified and check_db_health():
                    await send_startup_proactive_alert(client)
                    startup_notified = True

                url = f"https://api.telegram.org/bot{BOT_TOKEN}/getUpdates"
                resp = await client.get(url, params={"timeout": 20, "offset": offset})
                data = resp.json()

                if data.get("ok"):
                    for update in data.get("result", []):
                        offset = update["update_id"] + 1
                        bot_state["last_update_id"] = update["update_id"]
                        if "message" in update:
                            await handle_incoming_message(client, update["message"])
                else:
                    logger.warning("Telegram getUpdates returned non-ok: %s", data)
                    await asyncio.sleep(5)
            except asyncio.CancelledError:
                break
            except Exception as exc:
                logger.error("Polling error: %s", exc)
                await asyncio.sleep(POLL_INTERVAL)


@asynccontextmanager
async def lifespan(app: FastAPI):
    task = asyncio.create_task(telegram_polling_loop())
    yield
    task.cancel()


app = FastAPI(title="ClauseAI Telegram Assistant Bot", lifespan=lifespan)


@app.get("/health")
def health():
    db_ok = check_db_health()
    return {
        "status": "ok" if db_ok else "waiting_for_db",
        "service": "clauseai-telegram-bot",
        "database_connected": db_ok,
        "telegram_token_configured": bool(BOT_TOKEN),
        "telegram_polling_active": bot_state["polling_active"],
        "allowed_chat_configured": bool(ALLOWED_CHAT_ID),
        "messages_processed": bot_state["messages_processed"],
        "ai_provider": os.getenv("AI_PROVIDER", "gemini"),
    }