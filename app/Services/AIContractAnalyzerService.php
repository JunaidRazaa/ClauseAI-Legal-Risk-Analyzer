<?php

namespace App\Services;

use App\Models\Contract;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class AIContractAnalyzerService
{
    private const ALLOWED_CATEGORIES = [
        'Termination',
        'Indemnity',
        'Liability',
        'Payment',
        'Confidentiality',
        'Intellectual Property',
        'Governing Law',
        'Dispute Resolution',
        'Force Majeure',
        'Other',
    ];

    private const ALLOWED_OBLIGATION_TYPES = [
        'Renewal',
        'Notice Window',
        'Payment Milestone',
        'Expiration',
        'Compliance Deliverable',
    ];

    /**
     * Analyze a contract using the configured LLM provider (OpenAI or Gemini),
     * falling back to heuristic legal analysis if no API key is set and fallback is enabled.
     *
     * @return array{
     *     overall_risk_score: int,
     *     overall_risk_level: string,
     *     executive_summary: string,
     *     missing_clauses: array<int, string>,
     *     clauses: array<int, array<string, mixed>>,
     *     obligations: array<int, array<string, mixed>>,
     *     provider_used: string
     * }
     */
    public function analyze(Contract $contract): array
    {
        $rawText = trim((string) $contract->raw_text);
        if ($rawText === '') {
            throw new RuntimeException('Contract has no extracted text to analyze.');
        }

        $provider = strtolower((string) config('clauseai.ai_provider', 'openai'));
        $fallbackEnabled = (bool) config('clauseai.fallback_heuristic', true);

        // Truncate safely to ~45,000 characters to stay within token limits
        $trimmedText = mb_substr($rawText, 0, 45000);

        try {
            if ($provider === 'gemini') {
                $apiKey = (string) config('clauseai.gemini.api_key');
                if ($apiKey !== '') {
                    $result = $this->callGemini($trimmedText, $contract);
                    $result['provider_used'] = 'gemini:' . config('clauseai.gemini.model');
                    return $this->validateAndNormalizeResult($result);
                }
            } else {
                $apiKey = (string) config('clauseai.openai.api_key');
                if ($apiKey !== '') {
                    $result = $this->callOpenAI($trimmedText, $contract);
                    $result['provider_used'] = 'openai:' . config('clauseai.openai.model');
                    return $this->validateAndNormalizeResult($result);
                }
            }

            if (!$fallbackEnabled) {
                throw new RuntimeException("API key for AI provider '{$provider}' is not configured in .env.");
            }
        } catch (\Throwable $e) {
            Log::warning('ClauseAI LLM call failed, evaluating fallback.', [
                'provider' => $provider,
                'contract_id' => $contract->id,
                'error' => $e->getMessage(),
            ]);

            if (!$fallbackEnabled) {
                throw $e;
            }
        }

        $heuristic = $this->analyzeWithHeuristicEngine($trimmedText, $contract);
        $heuristic['provider_used'] = 'local_heuristic_engine';
        return $this->validateAndNormalizeResult($heuristic);
    }

    protected function buildSystemPrompt(): string
    {
        return <<<'PROMPT'
You are ClauseAI, a senior commercial legal counsel and contract risk analysis engine.
Analyze the provided legal contract text and return ONLY a valid JSON object matching this exact schema:
{
  "overall_risk_score": 0-100 integer,
  "overall_risk_level": "High" | "Medium" | "Low",
  "executive_summary": "Concise 3-5 sentence executive summary in plain business English.",
  "missing_clauses": ["Array of critical standard legal clauses missing from this contract"],
  "clauses": [
    {
      "clause_number": "e.g., 1.1 or Section 4",
      "clause_title": "Short descriptive title",
      "category": "Termination" | "Indemnity" | "Liability" | "Payment" | "Confidentiality" | "Intellectual Property" | "Governing Law" | "Dispute Resolution" | "Force Majeure" | "Other",
      "original_text": "Exact excerpt of the clause from the contract",
      "plain_language_summary": "Clear jargon-free explanation of what this means for a non-legal business stakeholder",
      "risk_level": "High" | "Medium" | "Low",
      "risk_score": 0-100 integer,
      "vulnerability_explanation": "Specific legal/commercial risk, one-sided trap, or ambiguity (null if Low risk with no issues)",
      "suggested_revision": "Actionable safer redline wording for High or Medium risk clauses (null if Low risk)",
      "is_ambiguous": true or false
    }
  ],
  "obligations": [
    {
      "title": "Short title of obligation or renewal milestone",
      "description": "What must be done and consequence of missing it",
      "obligation_type": "Renewal" | "Notice Window" | "Payment Milestone" | "Expiration" | "Compliance Deliverable",
      "due_date": "YYYY-MM-DD",
      "notice_days_before": 30
    }
  ]
}

Rules:
1. Segment all material clauses sequentially.
2. Flag unlimited liability, one-sided indemnity, auto-renewal traps, unilateral termination, broad IP assignment, and ambiguous terms ("sole discretion", "commercially reasonable", undefined timelines).
3. Risk scoring guidelines: High = 70-100, Medium = 35-69, Low = 0-34.
4. For obligations, infer realistic dates from the contract text or effective/expiration dates provided; always use YYYY-MM-DD format.
5. Output strictly valid JSON with no markdown code fences or extra commentary.
PROMPT;
    }

    protected function buildUserPrompt(string $text, Contract $contract): string
    {
        $effective = $contract->effective_date?->format('Y-m-d') ?? 'Not specified';
        $expiration = $contract->expiration_date?->format('Y-m-d') ?? 'Not specified';

        return <<<PROMPT
Contract Metadata:
- Title: {$contract->title}
- Counterparty: {$contract->counterparty_name}
- Type: {$contract->contract_type}
- Effective Date: {$effective}
- Expiration Date: {$expiration}

Full Contract Text:
{$text}
PROMPT;
    }

    protected function callOpenAI(string $text, Contract $contract): array
    {
        $baseUrl = rtrim((string) config('clauseai.openai.base_url'), '/');
        $model = (string) config('clauseai.openai.model', 'gpt-4o-mini');
        $apiKey = (string) config('clauseai.openai.api_key');

        $response = Http::withToken($apiKey)
            ->timeout((int) config('clauseai.ai_timeout', 120))
            ->acceptJson()
            ->post("{$baseUrl}/chat/completions", [
                'model' => $model,
                'temperature' => 0.15,
                'response_format' => ['type' => 'json_object'],
                'messages' => [
                    ['role' => 'system', 'content' => $this->buildSystemPrompt()],
                    ['role' => 'user', 'content' => $this->buildUserPrompt($text, $contract)],
                ],
            ]);

        if ($response->failed()) {
            throw new RuntimeException('OpenAI API error: ' . $response->status() . ' - ' . $response->body());
        }

        $content = (string) data_get($response->json(), 'choices.0.message.content', '');
        return $this->decodeJsonResponse($content);
    }

    protected function callGemini(string $text, Contract $contract): array
    {
        $baseUrl = rtrim((string) config('clauseai.gemini.base_url'), '/');
        $model = (string) config('clauseai.gemini.model', 'gemini-2.5-flash');
        $apiKey = (string) config('clauseai.gemini.api_key');

        $url = "{$baseUrl}/models/{$model}:generateContent?key={$apiKey}";

        $response = Http::timeout((int) config('clauseai.ai_timeout', 120))
            ->acceptJson()
            ->post($url, [
                'systemInstruction' => [
                    'parts' => [
                        ['text' => $this->buildSystemPrompt()],
                    ],
                ],
                'contents' => [
                    [
                        'role' => 'user',
                        'parts' => [
                            ['text' => $this->buildUserPrompt($text, $contract)],
                        ],
                    ],
                ],
                'generationConfig' => [
                    'temperature' => 0.15,
                    'responseMimeType' => 'application/json',
                ],
            ]);

        if ($response->failed()) {
            throw new RuntimeException('Gemini API error: ' . $response->status() . ' - ' . $response->body());
        }

        $content = (string) data_get($response->json(), 'candidates.0.content.parts.0.text', '');
        return $this->decodeJsonResponse($content);
    }

    protected function decodeJsonResponse(string $content): array
    {
        $cleaned = trim($content);
        $cleaned = preg_replace('/^```(?:json)?\s*/i', '', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\s*```$/', '', $cleaned) ?? $cleaned;

        $decoded = json_decode($cleaned, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('LLM returned invalid JSON payload.');
        }

        return $decoded;
    }

    /**
     * Built-in deterministic legal NLP heuristic analyzer.
     * Ensures full clause segmentation, risk scoring, and obligation extraction even offline/without API keys.
     */
    protected function analyzeWithHeuristicEngine(string $text, Contract $contract): array
    {
        $segments = preg_split('/\n(?=(?:Section\s+\d+|Article\s+\d+|\d+\.\s+[A-Z]|\d+\.\d+\s+))/i', $text) ?: [];
        if (count($segments) < 2) {
            $segments = preg_split('/\n\n+/', $text) ?: [$text];
        }

        $clauses = [];
        $foundCategories = [];
        $clauseIndex = 1;

        foreach ($segments as $segment) {
            $segment = trim($segment);
            if (mb_strlen($segment) < 40) {
                continue;
            }

            $lines = explode("\n", $segment, 2);
            $firstLine = trim($lines[0]);
            $clauseNumber = 'Section ' . $clauseIndex;
            $clauseTitle = mb_substr($firstLine, 0, 85);

            if (preg_match('/^(?:Section\s+|Article\s+)?(\d+(?:\.\d+)?)[\.\):]?\s*(.+)?$/i', $firstLine, $m)) {
                $clauseNumber = 'Section ' . $m[1];
                $clauseTitle = trim($m[2] ?? '') !== '' ? mb_substr(trim($m[2]), 0, 85) : "Clause {$m[1]}";
            }

            $lower = strtolower($segment);
            $category = $this->detectCategory($lower);
            $foundCategories[$category] = true;

            $riskScore = 22;
            $vulnerabilities = [];
            $revisions = [];
            $isAmbiguous = false;

            if (str_contains($lower, 'unlimited liability') || str_contains($lower, 'all direct and indirect damages')) {
                $riskScore = max($riskScore, 88);
                $vulnerabilities[] = 'Exposes the organization to uncapped financial liability including consequential or indirect damages.';
                $revisions[] = 'Cap aggregate liability at the total fees paid under this Agreement in the preceding twelve (12) months and exclude indirect or consequential damages.';
            }

            if (str_contains($lower, 'indemnify') && !str_contains($lower, 'mutual')) {
                $riskScore = max($riskScore, 78);
                $vulnerabilities[] = 'Appears to impose a unilateral indemnification obligation without reciprocal protection or liability cap.';
                $revisions[] = 'Make indemnification mutual and limit obligations to third-party claims arising from gross negligence, willful misconduct, or IP infringement.';
            }

            if (str_contains($lower, 'auto-renew') || str_contains($lower, 'automatically renew')) {
                $riskScore = max($riskScore, 74);
                $vulnerabilities[] = 'Contains an automatic renewal mechanism that can lock the organization into an unintended extension if the notice window is missed.';
                $revisions[] = 'Replace automatic renewal with mutual written renewal, or require at least 60 days advance written reminder from the vendor prior to any renewal window.';
            }

            if (str_contains($lower, 'terminate at any time') || str_contains($lower, 'without cause') || str_contains($lower, 'sole discretion')) {
                $riskScore = max($riskScore, 72);
                $vulnerabilities[] = 'Grants broad unilateral discretion or termination rights that may disrupt business continuity.';
                $revisions[] = 'Require a 30-day written cure period for material breaches and bilateral termination-for-convenience notice of at least 60 days.';
            }

            if (str_contains($lower, 'perpetual') || str_contains($lower, 'irrevocable') || str_contains($lower, 'all right, title, and interest')) {
                $riskScore = max($riskScore, 64);
                $vulnerabilities[] = 'Broad intellectual property assignment or perpetual license language may transfer background IP unintentionally.';
                $revisions[] = 'Explicitly carve out each party\'s Pre-Existing Background IP and limit licenses strictly to the term and scope of the Agreement.';
            }

            if (str_contains($lower, 'reasonable') || str_contains($lower, 'as soon as practicable') || str_contains($lower, 'sole discretion') || str_contains($lower, 'from time to time')) {
                $isAmbiguous = true;
                $riskScore = max($riskScore, 50);
                $vulnerabilities[] = 'Contains ambiguous or subjective phrasing ("reasonable", "sole discretion", or undefined timeframes) that may lead to enforcement disputes.';
                if (empty($revisions)) {
                    $revisions[] = 'Replace subjective qualifiers with objective service levels, measurable criteria, and explicit calendar-day deadlines.';
                }
            }

            $riskLevel = $riskScore >= 70 ? 'High' : ($riskScore >= 35 ? 'Medium' : 'Low');

            $clauses[] = [
                'clause_number' => $clauseNumber,
                'clause_title' => $clauseTitle,
                'category' => $category,
                'original_text' => mb_substr($segment, 0, 2500),
                'plain_language_summary' => $this->buildPlainLanguageSummary($category, $riskLevel, $contract->counterparty_name),
                'risk_level' => $riskLevel,
                'risk_score' => $riskScore,
                'vulnerability_explanation' => !empty($vulnerabilities) ? implode(' ', $vulnerabilities) : null,
                'suggested_revision' => !empty($revisions) ? implode(' ', $revisions) : null,
                'is_ambiguous' => $isAmbiguous,
            ];

            $clauseIndex++;
            if ($clauseIndex > 20) {
                break;
            }
        }

        if (empty($clauses)) {
            $clauses[] = [
                'clause_number' => 'Section 1',
                'clause_title' => 'General Contract Terms',
                'category' => 'Other',
                'original_text' => mb_substr($text, 0, 2000),
                'plain_language_summary' => "Outlines general commercial obligations between your organization and {$contract->counterparty_name}.",
                'risk_level' => 'Medium',
                'risk_score' => 45,
                'vulnerability_explanation' => 'Contract text lacks clearly numbered standard legal sections, increasing interpretive risk.',
                'suggested_revision' => 'Restructure the agreement into numbered sections covering Scope, Payment, Liability, Confidentiality, Termination, and Governing Law.',
                'is_ambiguous' => true,
            ];
        }

        $standardExpected = [
            'Limitation of Liability' => 'Liability',
            'Confidentiality & Data Protection' => 'Confidentiality',
            'Termination & Cure Period' => 'Termination',
            'Governing Law & Jurisdiction' => 'Governing Law',
            'Force Majeure' => 'Force Majeure',
            'Dispute Resolution' => 'Dispute Resolution',
        ];

        $missingClauses = [];
        foreach ($standardExpected as $label => $cat) {
            if (!isset($foundCategories[$cat])) {
                $missingClauses[] = $label;
            }
        }

        $scores = array_column($clauses, 'risk_score');
        $avgScore = (int) round(array_sum($scores) / max(count($scores), 1));
        $maxScore = (int) max($scores);
        $overallScore = (int) min(100, round(($avgScore * 0.6) + ($maxScore * 0.4) + (count($missingClauses) * 3)));
        $overallLevel = $overallScore >= 70 ? 'High' : ($overallScore >= 40 ? 'Medium' : 'Low');

        $highCount = count(array_filter($clauses, fn ($c) => $c['risk_level'] === 'High'));
        $summary = sprintf(
            'This %s with %s contains %d analyzed clauses with an overall risk score of %d/100 (%s Risk). '
            . '%d high-risk clause(s) and %d missing standard protective clause(s) were identified. '
            . 'Legal review is recommended prior to execution, focusing on liability exposure, renewal terms, and unilateral obligations.',
            $contract->contract_type,
            $contract->counterparty_name,
            count($clauses),
            $overallScore,
            $overallLevel,
            $highCount,
            count($missingClauses)
        );

        $expDate = $contract->expiration_date ?? Carbon::today()->addMonths(12);
        $obligations = [
            [
                'title' => 'Contract Expiration & Renewal Decision',
                'description' => "Review performance with {$contract->counterparty_name} and issue non-renewal or renegotiation notice before expiration.",
                'obligation_type' => 'Renewal',
                'due_date' => $expDate->format('Y-m-d'),
                'notice_days_before' => 60,
            ],
            [
                'title' => 'Formal Notice Window Deadline',
                'description' => 'Final date to submit written non-renewal notice to avoid unintended automatic extension.',
                'obligation_type' => 'Notice Window',
                'due_date' => $expDate->copy()->subDays(30)->format('Y-m-d'),
                'notice_days_before' => 30,
            ],
        ];

        return [
            'overall_risk_score' => $overallScore,
            'overall_risk_level' => $overallLevel,
            'executive_summary' => $summary,
            'missing_clauses' => $missingClauses,
            'clauses' => $clauses,
            'obligations' => $obligations,
        ];
    }

    protected function detectCategory(string $lower): string
    {
        return match (true) {
            str_contains($lower, 'terminat') || str_contains($lower, 'renewal') || str_contains($lower, 'cancel') => 'Termination',
            str_contains($lower, 'indemnif') || str_contains($lower, 'hold harmless') => 'Indemnity',
            str_contains($lower, 'liabilit') || str_contains($lower, 'damages') => 'Liability',
            str_contains($lower, 'payment') || str_contains($lower, 'invoice') || str_contains($lower, 'fee') || str_contains($lower, 'rent') => 'Payment',
            str_contains($lower, 'confidential') || str_contains($lower, 'non-disclosure') || str_contains($lower, 'proprietary') => 'Confidentiality',
            str_contains($lower, 'intellectual property') || str_contains($lower, 'copyright') || str_contains($lower, 'license') => 'Intellectual Property',
            str_contains($lower, 'governing law') || str_contains($lower, 'jurisdiction') => 'Governing Law',
            str_contains($lower, 'arbitrat') || str_contains($lower, 'dispute') || str_contains($lower, 'mediation') => 'Dispute Resolution',
            str_contains($lower, 'force majeure') || str_contains($lower, 'act of god') => 'Force Majeure',
            default => 'Other',
        };
    }

    protected function buildPlainLanguageSummary(string $category, string $riskLevel, string $counterparty): string
    {
        $prefix = $riskLevel === 'High'
            ? 'Caution: '
            : ($riskLevel === 'Medium' ? 'Note: ' : 'Standard term: ');

        return match ($category) {
            'Termination' => "{$prefix}Defines how and when you or {$counterparty} can end or renew the agreement, including required advance notice periods.",
            'Indemnity' => "{$prefix}Specifies who pays legal defense costs and damages if a third party files a claim related to this contract.",
            'Liability' => "{$prefix}Sets the maximum financial exposure each party faces if something goes wrong under the contract.",
            'Payment' => "{$prefix}Establishes pricing, invoicing schedules, late fees, and payment deadlines owed to or from {$counterparty}.",
            'Confidentiality' => "{$prefix}Requires sensitive business data shared with {$counterparty} to be kept private and restricts unauthorized disclosure.",
            'Intellectual Property' => "{$prefix}Clarifies who owns work products, software, designs, or inventions created or used during the engagement.",
            'Governing Law' => "{$prefix}Determines which state or country's laws apply if a legal disagreement arises.",
            'Dispute Resolution' => "{$prefix}Explains whether disagreements must be resolved through negotiation, binding arbitration, or court litigation.",
            'Force Majeure' => "{$prefix}Excuses performance delays caused by extraordinary events outside either party's control.",
            default => "{$prefix}Describes general operational responsibilities and commercial expectations with {$counterparty}.",
        };
    }

    protected function validateAndNormalizeResult(array $result): array
    {
        $overallScore = max(0, min(100, (int) ($result['overall_risk_score'] ?? 50)));
        $overallLevel = in_array($result['overall_risk_level'] ?? '', ['High', 'Medium', 'Low'], true)
            ? $result['overall_risk_level']
            : ($overallScore >= 70 ? 'High' : ($overallScore >= 35 ? 'Medium' : 'Low'));

        $clauses = [];
        foreach ((array) ($result['clauses'] ?? []) as $idx => $clause) {
            $score = max(0, min(100, (int) ($clause['risk_score'] ?? 25)));
            $level = in_array($clause['risk_level'] ?? '', ['High', 'Medium', 'Low'], true)
                ? $clause['risk_level']
                : ($score >= 70 ? 'High' : ($score >= 35 ? 'Medium' : 'Low'));

            $cat = (string) ($clause['category'] ?? 'Other');
            if (!in_array($cat, self::ALLOWED_CATEGORIES, true)) {
                $cat = 'Other';
            }

            $clauses[] = [
                'clause_number' => mb_substr((string) ($clause['clause_number'] ?? ('Section ' . ($idx + 1))), 0, 50),
                'clause_title' => mb_substr((string) ($clause['clause_title'] ?? 'Untitled Clause'), 0, 250),
                'category' => $cat,
                'original_text' => (string) ($clause['original_text'] ?? ''),
                'plain_language_summary' => (string) ($clause['plain_language_summary'] ?? 'No summary provided.'),
                'risk_level' => $level,
                'risk_score' => $score,
                'vulnerability_explanation' => !empty($clause['vulnerability_explanation']) ? (string) $clause['vulnerability_explanation'] : null,
                'suggested_revision' => !empty($clause['suggested_revision']) ? (string) $clause['suggested_revision'] : null,
                'is_ambiguous' => (bool) ($clause['is_ambiguous'] ?? false),
            ];
        }

        $obligations = [];
        foreach ((array) ($result['obligations'] ?? []) as $ob) {
            $obType = (string) ($ob['obligation_type'] ?? 'Renewal');
            if (!in_array($obType, self::ALLOWED_OBLIGATION_TYPES, true)) {
                $obType = 'Renewal';
            }

            try {
                $dueDate = Carbon::parse($ob['due_date'] ?? now()->addDays(60))->format('Y-m-d');
            } catch (\Throwable) {
                $dueDate = now()->addDays(60)->format('Y-m-d');
            }

            $obligations[] = [
                'title' => mb_substr((string) ($ob['title'] ?? 'Contract Milestone'), 0, 250),
                'description' => (string) ($ob['description'] ?? 'Scheduled contract obligation.'),
                'obligation_type' => $obType,
                'due_date' => $dueDate,
                'notice_days_before' => max(1, (int) ($ob['notice_days_before'] ?? 30)),
            ];
        }

        return [
            'overall_risk_score' => $overallScore,
            'overall_risk_level' => $overallLevel,
            'executive_summary' => (string) ($result['executive_summary'] ?? 'Analysis completed.'),
            'missing_clauses' => array_values(array_filter(array_map('strval', (array) ($result['missing_clauses'] ?? [])))),
            'clauses' => $clauses,
            'obligations' => $obligations,
            'provider_used' => (string) ($result['provider_used'] ?? 'unknown'),
        ];
    }
}
