<?php

namespace Database\Seeders;

use App\Models\AuditLog;
use App\Models\Contract;
use App\Models\ContractObligation;
use App\Models\SignatureRequest;
use App\Models\User;
use App\Notifications\ObligationRenewalNotification;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Seed Demo Users
        $admin = User::updateOrCreate(
            ['email' => 'junaid@clauseai.test'],
            [
                'name' => 'Muhammad Junaid',
                'password' => Hash::make('password'),
                'role' => 'admin',
                'organization' => 'ClauseAI Legal Operations',
                'email_verified_at' => now(),
            ]
        );

        $reviewer = User::updateOrCreate(
            ['email' => 'Abdul Rehman@clauseai.test'],
            [
                'name' => 'Maan Abbasi',
                'password' => Hash::make('password'),
                'role' => 'legal_reviewer',
                'organization' => 'Apex Corporate Counsel',
                'email_verified_at' => now(),
            ]
        );

        // Avoid duplicating seeded contracts if re-run
        if (Contract::count() > 0) {
            return;
        }

        $today = Carbon::today();

        // =========================================================================
        // CONTRACT 1: Enterprise SaaS Master Services Agreement (HIGH RISK - 82)
        // =========================================================================
        $saasContract = Contract::create([
            'user_id' => $admin->id,
            'title' => 'Enterprise SaaS Master Services Agreement',
            'counterparty_name' => 'CloudScale Technologies Inc.',
            'contract_type' => 'Service Agreement',
            'file_path' => 'contracts/demo_enterprise_saas_msa.pdf',
            'file_type' => 'pdf',
            'raw_text' => "ENTERPRISE SAAS MASTER SERVICES AGREEMENT\n\nSection 1. Scope of Services. CloudScale Technologies Inc. agrees to provide cloud analytics platform access to Customer.\n\nSection 4.2 Limitation of Liability. Customer shall remain liable for all direct, indirect, incidental, and consequential damages arising from unauthorized user access without monetary cap, while Vendor's aggregate liability shall not exceed one (1) month of fees.\n\nSection 5.1 Indemnification. Customer shall indemnify, defend, and hold harmless Vendor from any and all third-party claims, losses, and attorneys' fees arising out of Customer's use of the Services, regardless of Vendor's contributory negligence.\n\nSection 7.3 Term and Automatic Renewal. This Agreement shall automatically renew for successive twenty-four (24) month periods unless Customer delivers written non-renewal notice at least ninety (90) days prior to expiration.\n\nSection 8.1 Fees and Price Adjustments. Vendor may increase subscription fees from time to time at its sole discretion upon 15 days notice.\n\nSection 9.2 Intellectual Property & Feedback. Customer grants Vendor a perpetual, irrevocable, royalty-free license to incorporate any Customer feedback or configuration workflows into Vendor products.\n\nSection 12. Governing Law. This Agreement shall be governed by the laws of the State of Delaware.",
            'overall_risk_score' => 82,
            'overall_risk_level' => 'High',
            'executive_summary' => 'This Enterprise SaaS MSA with CloudScale Technologies Inc. presents severe commercial and legal exposure (82/100 High Risk). Three critical red flags require immediate negotiation: an asymmetric unlimited liability clause heavily favoring the vendor, a one-sided indemnification clause covering vendor negligence, and an aggressive 24-month automatic renewal lock-in with a 90-day notice trap. Additionally, key protective clauses including a Data Processing Addendum and SLA Uptime Credits are absent.',
            'missing_clauses' => [
                'Data Processing Addendum (GDPR / CCPA Compliance)',
                'Service Level Agreement (SLA) & Uptime Credits',
                'Force Majeure',
                'Data Ownership & Post-Termination Export Rights',
            ],
            'status' => 'analyzed',
            'effective_date' => $today->copy()->subMonths(10),
            'expiration_date' => $today->copy()->addDays(42),
        ]);

        $saasClauses = [
            [
                'clause_number' => 'Section 4.2',
                'clause_title' => 'Asymmetric Limitation of Liability',
                'category' => 'Liability',
                'original_text' => "Customer shall remain liable for all direct, indirect, incidental, and consequential damages arising from unauthorized user access without monetary cap, while Vendor's aggregate liability shall not exceed one (1) month of fees.",
                'plain_language_summary' => 'If a breach happens on your side, your company has unlimited financial exposure, whereas if CloudScale causes a major outage or data loss, their payout is capped at just 1 month of subscription fees.',
                'risk_level' => 'High',
                'risk_score' => 94,
                'vulnerability_explanation' => 'Extreme liability asymmetry: uncapped consequential damages for the Customer coupled with a nominal 1-month liability cap for the Vendor falls far below standard enterprise SaaS benchmarks.',
                'suggested_revision' => 'Neither party shall be liable for indirect, incidental, or consequential damages. Each party\'s aggregate liability under this Agreement shall be mutually capped at the total fees paid or payable in the twelve (12) months preceding the claim.',
                'is_ambiguous' => false,
            ],
            [
                'clause_number' => 'Section 5.1',
                'clause_title' => 'Unilateral Indemnification Obligation',
                'category' => 'Indemnity',
                'original_text' => "Customer shall indemnify, defend, and hold harmless Vendor from any and all third-party claims, losses, and attorneys' fees arising out of Customer's use of the Services, regardless of Vendor's contributory negligence.",
                'plain_language_summary' => 'You must pay all legal bills and settlements if anyone sues CloudScale over your use of the software—even if CloudScale was partly at fault—and CloudScale offers zero IP infringement protection in return.',
                'risk_level' => 'High',
                'risk_score' => 89,
                'vulnerability_explanation' => 'One-sided indemnity requiring Customer to cover Vendor\'s own contributory negligence with no reciprocal Vendor indemnity for intellectual property infringement or data breaches.',
                'suggested_revision' => 'Indemnification obligations shall be mutual. Vendor shall indemnify Customer against third-party IP infringement claims, and neither party shall indemnify the other to the extent a claim arises from the indemnified party\'s negligence or willful misconduct.',
                'is_ambiguous' => false,
            ],
            [
                'clause_number' => 'Section 7.3',
                'clause_title' => '24-Month Auto-Renewal & 90-Day Notice Window',
                'category' => 'Termination',
                'original_text' => 'This Agreement shall automatically renew for successive twenty-four (24) month periods unless Customer delivers written non-renewal notice at least ninety (90) days prior to expiration.',
                'plain_language_summary' => 'Unless you send a formal cancellation letter at least 3 months before the end date, you are automatically locked into paying for another 2 full years.',
                'risk_level' => 'High',
                'risk_score' => 81,
                'vulnerability_explanation' => 'Multi-year automatic renewal lock-in combined with a long 90-day advance notice window creates high operational risk of accidental renewal.',
                'suggested_revision' => 'This Agreement shall renew for successive twelve (12) month terms only upon mutual written confirmation, or with a 30-day non-renewal notice window following a mandatory 60-day advance written reminder from Vendor.',
                'is_ambiguous' => false,
            ],
            [
                'clause_number' => 'Section 8.1',
                'clause_title' => 'Unilateral Fee Escalation at Sole Discretion',
                'category' => 'Payment',
                'original_text' => 'Vendor may increase subscription fees from time to time at its sole discretion upon 15 days notice.',
                'plain_language_summary' => 'CloudScale can raise your subscription price by any amount, at any time, with only 15 days warning.',
                'risk_level' => 'Medium',
                'risk_score' => 68,
                'vulnerability_explanation' => 'Ambiguous wording ("from time to time", "sole discretion") allows uncapped mid-term price increases without budget predictability.',
                'suggested_revision' => 'Subscription fees shall remain fixed during the Initial Term. Any renewal fee increase shall occur no more than once annually, require 60 days prior written notice, and be capped at the lesser of 5% or CPI.',
                'is_ambiguous' => true,
            ],
            [
                'clause_number' => 'Section 9.2',
                'clause_title' => 'Perpetual Feedback & Workflow License',
                'category' => 'Intellectual Property',
                'original_text' => 'Customer grants Vendor a perpetual, irrevocable, royalty-free license to incorporate any Customer feedback or configuration workflows into Vendor products.',
                'plain_language_summary' => 'Any custom workflows or product suggestions your team shares with CloudScale can be permanently reused by CloudScale for other customers, including competitors.',
                'risk_level' => 'Medium',
                'risk_score' => 54,
                'vulnerability_explanation' => 'Including "configuration workflows" inside a perpetual feedback license could expose proprietary business processes.',
                'suggested_revision' => 'Limit the feedback license strictly to voluntary product enhancement suggestions and expressly exclude Customer Confidential Information and proprietary configuration workflows.',
                'is_ambiguous' => true,
            ],
            [
                'clause_number' => 'Section 12',
                'clause_title' => 'Governing Law (State of Delaware)',
                'category' => 'Governing Law',
                'original_text' => 'This Agreement shall be governed by and construed in accordance with the internal laws of the State of Delaware, without regard to conflict of law principles.',
                'plain_language_summary' => 'Any legal disputes under this contract will be interpreted using Delaware state law, which is standard for US commercial agreements.',
                'risk_level' => 'Low',
                'risk_score' => 15,
                'vulnerability_explanation' => null,
                'suggested_revision' => null,
                'is_ambiguous' => false,
            ],
        ];

        foreach ($saasClauses as $clause) {
            $saasContract->clauses()->create($clause);
        }

        $saasObligationDueSoon = $saasContract->obligations()->create([
            'title' => 'Non-Renewal Notice Cutoff (90-Day Trap)',
            'description' => 'Must submit written non-renewal notice to CloudScale Legal before this deadline to prevent automatic 24-month lock-in.',
            'obligation_type' => 'Notice Window',
            'due_date' => $today->copy()->addDays(12),
            'notice_days_before' => 30,
            'status' => 'notified',
            'last_notified_at' => now()->subDay(),
        ]);

        $saasObligationOverdue = $saasContract->obligations()->create([
            'title' => 'Quarterly SOC 2 Security Attestation Review',
            'description' => 'Request and verify CloudScale Technologies Inc. annual SOC 2 Type II compliance report.',
            'obligation_type' => 'Compliance Deliverable',
            'due_date' => $today->copy()->subDays(4),
            'notice_days_before' => 15,
            'status' => 'overdue',
            'last_notified_at' => now()->subDays(2),
        ]);

        $saasContract->obligations()->create([
            'title' => 'Master Services Agreement Expiration',
            'description' => 'Initial term expires unless renewed or renegotiated under revised liability terms.',
            'obligation_type' => 'Expiration',
            'due_date' => $today->copy()->addDays(42),
            'notice_days_before' => 60,
            'status' => 'pending',
        ]);

        // =========================================================================
        // CONTRACT 2: Mutual Non-Disclosure Agreement (LOW RISK - 24, SIGNED)
        // =========================================================================
        $ndaContract = Contract::create([
            'user_id' => $reviewer->id,
            'title' => 'Mutual Non-Disclosure Agreement',
            'counterparty_name' => 'Horizon FinTech Labs',
            'contract_type' => 'NDA',
            'file_path' => 'contracts/demo_mutual_nda.docx',
            'file_type' => 'docx',
            'raw_text' => "MUTUAL NON-DISCLOSURE AGREEMENT\n\nSection 1. Definition of Confidential Information. Confidential Information includes technical, financial, and business data disclosed by either party marked as confidential.\n\nSection 2. Mutual Confidentiality Obligations. Each Receiving Party shall protect Confidential Information using the same degree of care it uses for its own confidential information, but no less than reasonable care, for a period of three (3) years.\n\nSection 3. Return or Destruction of Materials. Upon written request, Receiving Party shall promptly return or certify destruction of all Confidential Information.\n\nSection 4. Dispute Resolution & Governing Law. Governed by the laws of New York with good-faith executive negotiation prior to litigation.",
            'overall_risk_score' => 24,
            'overall_risk_level' => 'Low',
            'executive_summary' => 'This Mutual NDA with Horizon FinTech Labs is well-balanced and commercially standard (24/100 Low Risk). Confidentiality obligations are reciprocal with a reasonable 3-year survival period and clear return-or-destruction procedures. Only minor wording refinement around defining "promptly" is suggested. Approved and executed via e-signature.',
            'missing_clauses' => [
                'Residuals Clause Clarification',
            ],
            'status' => 'signed',
            'effective_date' => $today->copy()->subMonths(2),
            'expiration_date' => $today->copy()->addMonths(34),
        ]);

        foreach ([
            [
                'clause_number' => 'Section 1',
                'clause_title' => 'Definition of Confidential Information',
                'category' => 'Confidentiality',
                'original_text' => 'Confidential Information includes all non-public technical, financial, customer, and strategic business data disclosed by either party, whether orally or in writing, that is designated as confidential or reasonably understood to be confidential.',
                'plain_language_summary' => 'Both companies agree to treat shared non-public business, financial, and technical data as confidential.',
                'risk_level' => 'Low',
                'risk_score' => 18,
                'vulnerability_explanation' => null,
                'suggested_revision' => null,
                'is_ambiguous' => false,
            ],
            [
                'clause_number' => 'Section 2',
                'clause_title' => 'Reciprocal 3-Year Protection Standard',
                'category' => 'Confidentiality',
                'original_text' => 'Each Receiving Party shall protect the Disclosing Party\'s Confidential Information using at least the same degree of care it uses for its own similar information, and in no event less than reasonable care, for three (3) years from disclosure.',
                'plain_language_summary' => 'Both parties must safeguard each other\'s secrets for 3 years using standard security precautions.',
                'risk_level' => 'Low',
                'risk_score' => 20,
                'vulnerability_explanation' => null,
                'suggested_revision' => null,
                'is_ambiguous' => false,
            ],
            [
                'clause_number' => 'Section 3',
                'clause_title' => 'Return or Destruction of Materials',
                'category' => 'Termination',
                'original_text' => 'Upon written request or termination of discussions, the Receiving Party shall promptly return or certify the destruction of all tangible and electronic copies of Confidential Information.',
                'plain_language_summary' => 'If discussions end or either party asks, all shared files must be returned or deleted, though the exact number of days is not stated.',
                'risk_level' => 'Medium',
                'risk_score' => 38,
                'vulnerability_explanation' => 'The term "promptly" is ambiguous without a fixed deadline, and there is no carve-out for automated IT archival backups.',
                'suggested_revision' => 'Specify "within fifteen (15) business days" instead of "promptly" and add a standard carve-out for automated backup archives retained in the ordinary course of IT operations.',
                'is_ambiguous' => true,
            ],
            [
                'clause_number' => 'Section 4',
                'clause_title' => 'Governing Law & Executive Escalation',
                'category' => 'Dispute Resolution',
                'original_text' => 'This Agreement is governed by the laws of the State of New York. Before commencing litigation, senior executives of both parties shall meet in good faith for fifteen (15) days to resolve any dispute.',
                'plain_language_summary' => 'New York law applies, and executives from both sides must try to resolve disagreements amicably for 15 days before going to court.',
                'risk_level' => 'Low',
                'risk_score' => 16,
                'vulnerability_explanation' => null,
                'suggested_revision' => null,
                'is_ambiguous' => false,
            ],
        ] as $clause) {
            $ndaContract->clauses()->create($clause);
        }

        $ndaContract->obligations()->create([
            'title' => 'NDA Confidentiality Term Expiration',
            'description' => 'Three-year mutual confidentiality obligation period concludes unless extended by definitive agreement.',
            'obligation_type' => 'Expiration',
            'due_date' => $today->copy()->addMonths(34),
            'notice_days_before' => 30,
            'status' => 'pending',
        ]);

        SignatureRequest::create([
            'contract_id' => $ndaContract->id,
            'provider' => 'sandbox',
            'envelope_id' => 'SIM-NDA-2025-88412A',
            'signer_name' => 'Elena Rostova (VP Legal, Horizon FinTech)',
            'signer_email' => 'elena.rostova@horizonfintech.test',
            'status' => 'signed',
            'signing_url' => url('/sign/sandbox/SIM-NDA-2025-88412A'),
            'signed_document_path' => 'signed_contracts/SIM-NDA-2025-88412A_certificate.txt',
            'sent_at' => now()->subDays(18),
            'completed_at' => now()->subDays(16),
        ]);

        // =========================================================================
        // CONTRACT 3: Commercial Office Lease (MEDIUM RISK - 58, SENT FOR SIGNATURE)
        // =========================================================================
        $leaseContract = Contract::create([
            'user_id' => $admin->id,
            'title' => 'Commercial Office Lease Agreement',
            'counterparty_name' => 'Metropolitan Prime Properties LLC',
            'contract_type' => 'Lease',
            'file_path' => 'contracts/demo_commercial_office_lease.pdf',
            'file_type' => 'pdf',
            'raw_text' => "COMMERCIAL OFFICE LEASE AGREEMENT\n\nSection 2.1 Base Rent & Annual Escalation. Monthly base rent is $18,500 with a fixed 6% annual escalation.\n\nSection 5.4 Holdover Penalty. Remaining in possession after expiration without written consent triggers 200% holdover rent.\n\nSection 7.1 Subleasing and Assignment. Tenant shall not assign or sublease any portion of the Premises without Landlord's prior written consent, which may be withheld at Landlord's sole discretion.\n\nSection 9.1 Repair and Structural Maintenance. Tenant is responsible for all interior and HVAC repairs regardless of age of equipment.\n\nSection 11. Force Majeure. Neither party shall be liable for delays caused by natural disasters or government orders, except Tenant's obligation to pay rent shall never be abated.",
            'overall_risk_score' => 58,
            'overall_risk_level' => 'Medium',
            'executive_summary' => 'This Commercial Office Lease with Metropolitan Prime Properties LLC carries moderate commercial risk (58/100 Medium Risk). Key negotiation points include a steep 200% holdover penalty, landlord sole-discretion restrictions on subleasing, and tenant responsibility for aging HVAC equipment. The agreement is currently dispatched for executive e-signature in Sandbox Demo Mode.',
            'missing_clauses' => [
                'Tenant Improvement Allowance Cap & Schedule',
                'Rent Abatement for Extended Utility Outages',
            ],
            'status' => 'sent_for_signature',
            'effective_date' => $today->copy()->addDays(15),
            'expiration_date' => $today->copy()->addMonths(36),
        ]);

        foreach ([
            [
                'clause_number' => 'Section 2.1',
                'clause_title' => 'Base Rent & 6% Annual Escalation',
                'category' => 'Payment',
                'original_text' => 'Tenant shall pay monthly Base Rent of $18,500 on the first business day of each month, subject to an automatic 6% annual escalation on each lease anniversary.',
                'plain_language_summary' => 'Rent starts at $18,500/month and automatically increases by 6% every year, which is above typical market inflation rates.',
                'risk_level' => 'Medium',
                'risk_score' => 58,
                'vulnerability_explanation' => 'A 6% fixed annual escalation exceeds the commercial office market norm of 2.5%–3.5% per year.',
                'suggested_revision' => 'Reduce the annual Base Rent escalation from 6% to a fixed 3% per annum.',
                'is_ambiguous' => false,
            ],
            [
                'clause_number' => 'Section 5.4',
                'clause_title' => '200% Holdover Rent Penalty',
                'category' => 'Termination',
                'original_text' => 'If Tenant remains in possession of the Premises after expiration without Landlord\'s express written consent, Tenant shall pay holdover rent equal to 200% of the last monthly Base Rent plus consequential damages.',
                'plain_language_summary' => 'If your move-out is delayed even slightly past the lease end date without permission, rent doubles immediately and you could owe extra damages.',
                'risk_level' => 'High',
                'risk_score' => 76,
                'vulnerability_explanation' => '200% holdover rent combined with consequential damages exposure is punitive and risky during office relocations.',
                'suggested_revision' => 'Cap holdover rent at 125% for the first 60 days and 150% thereafter, and exclude consequential damages unless holdover exceeds 60 days.',
                'is_ambiguous' => false,
            ],
            [
                'clause_number' => 'Section 7.1',
                'clause_title' => 'Subleasing Restriction at Sole Discretion',
                'category' => 'Other',
                'original_text' => 'Tenant shall not assign this Lease or sublease any portion of the Premises without Landlord\'s prior written consent, which may be withheld in Landlord\'s sole discretion.',
                'plain_language_summary' => 'You cannot sublease unused office space or transfer the lease during a merger unless the landlord agrees—and they can say no for any reason.',
                'risk_level' => 'Medium',
                'risk_score' => 62,
                'vulnerability_explanation' => 'Landlord "sole discretion" prevents operational flexibility and lacks a Permitted Transfer carve-out for corporate affiliates or M&A.',
                'suggested_revision' => 'Require that Landlord\'s consent shall "not be unreasonably withheld, conditioned, or delayed," and add a Permitted Transfer carve-out for affiliates and corporate reorganizations.',
                'is_ambiguous' => true,
            ],
            [
                'clause_number' => 'Section 11',
                'clause_title' => 'Force Majeure Without Rent Abatement',
                'category' => 'Force Majeure',
                'original_text' => 'Neither party shall be liable for performance delays caused by acts of God, natural disasters, or government orders; provided, however, that Tenant\'s obligation to pay Base Rent shall never be abated or excused.',
                'plain_language_summary' => 'If a disaster or government shutdown makes the office unusable, the landlord is excused from obligations, but you still have to keep paying full rent.',
                'risk_level' => 'Medium',
                'risk_score' => 55,
                'vulnerability_explanation' => 'Excludes rent abatement even when the premises become legally or physically untenantable.',
                'suggested_revision' => 'Provide proportionate rent abatement if a Force Majeure event or casualty renders the Premises untenantable for more than ten (10) consecutive business days.',
                'is_ambiguous' => false,
            ],
        ] as $clause) {
            $leaseContract->clauses()->create($clause);
        }

        $leaseContract->obligations()->create([
            'title' => 'Security Deposit & First Month Payment Milestone',
            'description' => 'Wire $37,000 security deposit and initial month rent prior to key handover.',
            'obligation_type' => 'Payment Milestone',
            'due_date' => $today->copy()->addDays(9),
            'notice_days_before' => 14,
            'status' => 'pending',
        ]);

        $leaseContract->obligations()->create([
            'title' => 'Lease Renewal Option Notice Window',
            'description' => 'Exercise 3-year renewal option at pre-negotiated market rate.',
            'obligation_type' => 'Renewal',
            'due_date' => $today->copy()->addMonths(30),
            'notice_days_before' => 90,
            'status' => 'pending',
        ]);

        SignatureRequest::create([
            'contract_id' => $leaseContract->id,
            'provider' => 'sandbox',
            'envelope_id' => 'SIM-LEASE-2025-44109B',
            'signer_name' => 'David Chen (Managing Director, Metropolitan Prime)',
            'signer_email' => 'd.chen@metroprime.test',
            'status' => 'sent',
            'signing_url' => url('/sign/sandbox/SIM-LEASE-2025-44109B'),
            'sent_at' => now()->subHours(5),
        ]);

        // =========================================================================
        // IMMUTABLE AUDIT LOGS
        // =========================================================================
        $logs = [
            [
                'contract_id' => $saasContract->id,
                'user_id' => $admin->id,
                'action' => 'CONTRACT_UPLOADED',
                'description' => 'Uploaded pdf contract "Enterprise SaaS Master Services Agreement" with counterparty CloudScale Technologies Inc.',
                'ip_address' => '192.168.1.24',
                'created_at' => now()->subDays(5),
            ],
            [
                'contract_id' => $saasContract->id,
                'user_id' => $admin->id,
                'action' => 'AI_ANALYSIS_COMPLETED',
                'description' => 'AI analysis completed. Extracted 6 clauses; overall risk score: 82/100 (High).',
                'ip_address' => '192.168.1.24',
                'created_at' => now()->subDays(5)->addMinutes(1),
            ],
            [
                'contract_id' => $saasContract->id,
                'user_id' => $admin->id,
                'action' => 'RISK_FLAGGED',
                'description' => 'Flagged 3 high-risk clauses (Asymmetric Liability, Unilateral Indemnity, 24-Month Auto-Renewal) and 4 missing standard clauses.',
                'ip_address' => '192.168.1.24',
                'created_at' => now()->subDays(5)->addMinutes(2),
            ],
            [
                'contract_id' => $ndaContract->id,
                'user_id' => $reviewer->id,
                'action' => 'CONTRACT_SIGNED',
                'description' => 'Contract "Mutual Non-Disclosure Agreement" electronically signed by Elena Rostova (elena.rostova@horizonfintech.test).',
                'ip_address' => '10.0.4.18',
                'created_at' => now()->subDays(3),
            ],
            [
                'contract_id' => $leaseContract->id,
                'user_id' => $admin->id,
                'action' => 'SIGNATURE_DISPATCHED',
                'description' => 'Dispatched "Commercial Office Lease Agreement" for e-signature to David Chen (d.chen@metroprime.test) via sandbox [Envelope: SIM-LEASE-2025-44109B].',
                'ip_address' => '192.168.1.24',
                'created_at' => now()->subHours(5),
            ],
            [
                'contract_id' => $saasContract->id,
                'user_id' => null,
                'action' => 'RENEWAL_ALERT_SENT',
                'description' => 'Dispatched proactive due_soon alert for "Non-Renewal Notice Cutoff (90-Day Trap)" to 2 stakeholder(s).',
                'ip_address' => '127.0.0.1',
                'created_at' => now()->subHours(2),
            ],
        ];

        foreach ($logs as $log) {
            AuditLog::create($log);
        }

        // Seed initial database notifications so the navbar bell has live unread alerts
        $admin->notifyNow(new ObligationRenewalNotification($saasObligationDueSoon, 'due_soon'));
        $admin->notifyNow(new ObligationRenewalNotification($saasObligationOverdue, 'overdue'));
        $reviewer->notifyNow(new ObligationRenewalNotification($saasObligationDueSoon, 'due_soon'));
    }
}
