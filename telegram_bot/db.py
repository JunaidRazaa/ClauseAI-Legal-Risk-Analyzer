import os
from datetime import date, datetime
from typing import Any
import pymysql
from pymysql.cursors import DictCursor


def get_connection():
    return pymysql.connect(
        host=os.getenv("DB_HOST", "mysql"),
        port=int(os.getenv("DB_PORT", "3306")),
        user=os.getenv("DB_USERNAME", "clauseai_user"),
        password=os.getenv("DB_PASSWORD", "clauseai_pass"),
        database=os.getenv("DB_DATABASE", "clauseai_bot_db"),
        charset="utf8mb4",
        cursorclass=DictCursor,
        autocommit=True,
    )


def check_db_health() -> bool:
    try:
        conn = get_connection()
        with conn.cursor() as cur:
            cur.execute("SELECT 1")
        conn.close()
        return True
    except Exception:
        return False


def fetch_portfolio_snapshot() -> dict[str, Any]:
    conn = get_connection()
    try:
        with conn.cursor() as cur:
            cur.execute(
                """
                SELECT id, title, counterparty_name, contract_type,
                       overall_risk_score, overall_risk_level, status,
                       effective_date, expiration_date, executive_summary
                FROM contracts
                ORDER BY overall_risk_score DESC, id DESC
                """
            )
            contracts = cur.fetchall()

            cur.execute(
                """
                SELECT cc.id, cc.contract_id, c.title AS contract_title,
                       cc.clause_number, cc.clause_title, cc.category,
                       cc.risk_level, cc.risk_score, cc.plain_language_summary,
                       cc.vulnerability_explanation, cc.suggested_revision
                FROM contract_clauses cc
                JOIN contracts c ON c.id = cc.contract_id
                ORDER BY cc.risk_score DESC
                """
            )
            clauses = cur.fetchall()

            cur.execute(
                """
                SELECT co.id, co.contract_id, c.title AS contract_title,
                       c.counterparty_name, co.title, co.obligation_type,
                       co.due_date, co.notice_days_before, co.status
                FROM contract_obligations co
                JOIN contracts c ON c.id = co.contract_id
                ORDER BY co.due_date ASC
                """
            )
            obligations = cur.fetchall()

            cur.execute(
                """
                SELECT sr.id, c.title AS contract_title, sr.signer_name,
                       sr.signer_email, sr.provider, sr.status, sr.envelope_id
                FROM signature_requests sr
                JOIN contracts c ON c.id = sr.contract_id
                ORDER BY sr.id DESC
                """
            )
            signatures = cur.fetchall()

        return {
            "contracts": contracts,
            "clauses": clauses,
            "obligations": obligations,
            "signatures": signatures,
        }
    finally:
        conn.close()


def log_bot_audit(action: str, description: str, metadata_json: str | None = None):
    try:
        conn = get_connection()
        with conn.cursor() as cur:
            cur.execute(
                """
                INSERT INTO audit_logs (contract_id, user_id, action, description, ip_address, metadata, created_at)
                VALUES (NULL, NULL, %s, %s, %s, %s, %s)
                """,
                (
                    action[:100],
                    description,
                    "telegram-bot",
                    metadata_json,
                    datetime.utcnow().strftime("%Y-%m-%d %H:%M:%S"),
                ),
            )
        conn.close()
    except Exception:
        pass


def days_until(d: Any) -> int:
    if isinstance(d, datetime):
        target = d.date()
    elif isinstance(d, date):
        target = d
    else:
        target = datetime.strptime(str(d)[:10], "%Y-%m-%d").date()
    return (target - date.today()).days
