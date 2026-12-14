import os
import httpx
from db import days_until


def build_context_text(snapshot: dict) -> str:
    lines = ["=== CLAUSEAI LIVE CONTRACT PORTFOLIO ==="]
    for c in snapshot["contracts"]:
        lines.append(
            f"- Contract #{c['id']}: {c['title']} | Counterparty: {c['counterparty_name']} | "
            f"Type: {c['contract_type']} | Risk: {c['overall_risk_level']} ({c['overall_risk_score']}/100) | "
            f"Status: {c['status']} | Expires: {c['expiration_date']}"
        )
        if c.get("executive_summary"):
            lines.append(f"  Summary: {c['executive_summary']}")

    lines.append("\n=== HIGH & MEDIUM RISK CLAUSES ===")
    for cl in snapshot["clauses"]:
        if cl["risk_level"] in ("High", "Medium"):
            lines.append(
                f"- [{cl['risk_level']} {cl['risk_score']}/100] {cl['contract_title']} -> "
                f"{cl['clause_number']} {cl['clause_title']} ({cl['category']}): "
                f"{cl['plain_language_summary']} | Vulnerability: {cl.get('vulnerability_explanation') or 'N/A'}"
            )

    lines.append("\n=== OBLIGATIONS & RENEWAL DEADLINES ===")
    for ob in snapshot["obligations"]:
        d_left = days_until(ob["due_date"])
        lines.append(
            f"- {ob['contract_title']} -> {ob['title']} ({ob['obligation_type']}) | "
            f"Due: {ob['due_date']} ({d_left} days remaining) | Status: {ob['status']}"
        )

    lines.append("\n=== E-SIGNATURE REQUESTS ===")
    for sig in snapshot["signatures"]:
        lines.append(
            f"- {sig['contract_title']} -> Signer: {sig['signer_name']} | "
            f"Status: {sig['status']} | Envelope: {sig['envelope_id']}"
        )

    return "\n".join(lines)


async def ask_contract_ai(question: str, snapshot: dict) -> str:
    provider = os.getenv("AI_PROVIDER", "gemini").strip().lower()
    context_text = build_context_text(snapshot)

    system_prompt = (
        "You are ClauseAI Telegram Legal Assistant. Answer the user's question concisely and accurately "
        "using ONLY the live contract portfolio data provided below. Highlight risk scores, renewal deadlines, "
        "and actionable next steps in plain business English. Keep formatting clean for Telegram (no complex markdown tables)."
    )
    user_prompt = f"{context_text}\n\nUser Question:\n{question}"

    if provider == "openai" and os.getenv("OPENAI_API_KEY", "").strip():
        return await _call_openai(system_prompt, user_prompt)

    if os.getenv("GEMINI_API_KEY", "").strip():
        return await _call_gemini(system_prompt, user_prompt)

    if os.getenv("OPENAI_API_KEY", "").strip():
        return await _call_openai(system_prompt, user_prompt)

    return _offline_grounded_answer(question, snapshot)


async def _call_gemini(system_prompt: str, user_prompt: str) -> str:
    api_key = os.getenv("GEMINI_API_KEY", "").strip()
    model = os.getenv("GEMINI_MODEL", "gemini-2.5-flash").strip()
    base_url = os.getenv("GEMINI_BASE_URL", "https://generativelanguage.googleapis.com/v1beta").rstrip("/")
    url = f"{base_url}/models/{model}:generateContent?key={api_key}"

    payload = {
        "systemInstruction": {"parts": [{"text": system_prompt}]},
        "contents": [{"role": "user", "parts": [{"text": user_prompt}]}],
        "generationConfig": {"temperature": 0.2},
    }

    async with httpx.AsyncClient(timeout=45.0) as client:
        resp = await client.post(url, json=payload)
        resp.raise_for_status()
        data = resp.json()
        return (
            data.get("candidates", [{}])[0]
            .get("content", {})
            .get("parts", [{}])[0]
            .get("text", "No AI response generated.")
            .strip()
        )


async def _call_openai(system_prompt: str, user_prompt: str) -> str:
    api_key = os.getenv("OPENAI_API_KEY", "").strip()
    model = os.getenv("OPENAI_MODEL", "gpt-4o-mini").strip()
    base_url = os.getenv("OPENAI_BASE_URL", "https://api.openai.com/v1").rstrip("/")

    headers = {"Authorization": f"Bearer {api_key}", "Content-Type": "application/json"}
    payload = {
        "model": model,
        "temperature": 0.2,
        "messages": [
            {"role": "system", "content": system_prompt},
            {"role": "user", "content": user_prompt},
        ],
    }

    async with httpx.AsyncClient(timeout=45.0) as client:
        resp = await client.post(f"{base_url}/chat/completions", headers=headers, json=payload)
        resp.raise_for_status()
        data = resp.json()
        return data["choices"][0]["message"]["content"].strip()


def _offline_grounded_answer(question: str, snapshot: dict) -> str:
    q = question.lower()
    contracts = snapshot["contracts"]
    clauses = snapshot["clauses"]
    obligations = snapshot["obligations"]

    high_contracts = [c for c in contracts if c["overall_risk_level"] == "High"]
    high_clauses = [cl for cl in clauses if cl["risk_level"] == "High"]
    urgent_obs = [o for o in obligations if o["status"] != "completed" and days_until(o["due_date"]) <= 30]

    lines = ["ClauseAI Portfolio Brief (Local Grounded Engine):"]

    if "renew" in q or "expir" in q or "deadline" in q or "notice" in q:
        if urgent_obs:
            lines.append("\nUrgent Deadlines (<= 30 days / overdue):")
            for ob in urgent_obs:
                d = days_until(ob["due_date"])
                status_tag = f"OVERDUE by {abs(d)}d" if d < 0 else f"Due in {d}d"
                lines.append(f"• {ob['contract_title']}: {ob['title']} ({status_tag} - {ob['due_date']})")
        else:
            lines.append("No obligations due within the next 30 days.")
        return "\n".join(lines)

    if high_contracts:
        lines.append(f"\nHigh-Risk Contracts ({len(high_contracts)}):")
        for c in high_contracts:
            lines.append(f"• {c['title']} ({c['counterparty_name']}) — Score: {c['overall_risk_score']}/100")

    if high_clauses:
        lines.append(f"\nTop Flagged Clauses ({len(high_clauses)}):")
        for cl in high_clauses[:4]:
            lines.append(f"• {cl['contract_title']} [{cl['clause_number']} {cl['clause_title']}]: {cl['plain_language_summary']}")

    if urgent_obs:
        lines.append(f"\nImmediate Renewal/Compliance Alerts ({len(urgent_obs)}):")
        for ob in urgent_obs[:3]:
            d = days_until(ob["due_date"])
            lines.append(f"• {ob['title']} ({ob['contract_title']}) — {'Overdue' if d < 0 else f'In {d} days'}")

    lines.append("\nTip: Add GEMINI_API_KEY or OPENAI_API_KEY in .env for full generative LLM responses.")
    return "\n".join(lines)
