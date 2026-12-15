# Revisions gap analysis

Status of each revision item (11 to 33) against the code, the local test run, and `docs/OCR_EVALUATION.md`.
Date of run: 2026-12-15, branch `revisions-gap-analysis`, base commit `e9b1f82`.

Status key: **Covered** = a passing test shows it. **Partial** = code exists but a test fails or evidence is missing.
**Missing** = no code or evidence found. **External** = needs MAO personnel, the live system, or measurement; code alone cannot finish it.

Local test run: 22 test files pass fully. 7 files have failing checks. About 20 files need a dedicated `*_test` MySQL database
that was not available in this environment, so those results are **not verified** here. `ocr_evaluation_test.php` exceeded 60 s and was not completed.

| # | Revision item | Status | Evidence |
|---|---|---|---|
| 11 | Approved documentary requirements table | External / Partial | `DocumentRequirements.php` holds the rules; no table prepared; needs MAO confirmation. |
| 12 | Transaction-specific requirement checking | Covered | `document_requirements_test.php` 20/20 passed. |
| 13 | Land transfer information and representative application | Missing | No representative end-to-end application found. |
| 14 | Duplicate request prevention | Partial (not verified) | `sms_duplicate_test.php` needs `*_test` DB; not run. |
| 15 | Continue later (drafts) | Partial (not verified) | `drafts.php`, `cleanup-drafts.php`, drafts migration exist; no passing test identified. |
| 16 | Request status, approval, and roles | Partial | `staff_ops_refinements_test.php`: "Staff see Approve, which saves the existing Out for Release status" fails. `announcement_roles_ui_test.php`: 4 Admin view checks fail. Unauthorized approval test needs DB. |
| 17 | Previous OCR failure (name and ID type) | Partial | `ocr_service_test.php` 1 fail (PNG/WebP/12 MP image preparation). `OCR_EVALUATION.md`: name correct on 69% to 92% of synthetic cards by type; "unverified" on blurry, glare and low-resolution cards. The earlier failure is not shown as resolved. |
| 18 | Missing-document detection vs content validation | Partial | `ai_document_analysis_test.php` 1 fail: a clean, readable result still reports a name finding and "passed" (classify). |
| 19 | Incorrect uploads (e.g. unrelated image in ID field) | Partial (not verified) | Relevant checks exist in `ai_document_analysis_test.php`; the specific wrong-image case was not confirmed. |
| 20 | Government ID recognition | Covered (synthetic) | `id_field_extraction_test.php` 101/101, `id_front_back_test.php` 66/66; `OCR_EVALUATION.md` classification 78% to 100% by type. Synthetic cards only. |
| 21 | Applicant name matching | Partial | `staff_ops_refinements_test.php`: "the client's full submitted name is shown as entered" fails. Name-match cases for different and unreadable names not confirmed. |
| 22 | Document readability (blur, crop, unreadable) | Partial | `ocr_service_test.php` and `ocr_scenarios_test.php` (temp-folder cleanup) fail. Blurred and low-resolution fixtures are "unverified", which is the intended safe outcome. |
| 23 | Existing validation rules table | Missing | No table written; needs MAO confirmation. |
| 24 | About 20 scenario accuracy table | External / Missing | Needs MAO expected outcomes and a comparison run. |
| 25 | Handling incorrect AI results | Missing (not verified) | No staff correction flow test found. |
| 26 | AI processing time | Partial / External | `staff_ops_refinements_test.php`: timer and Processing End checks fail (13 failures). No measured AI check time in the docs. |
| 27 | AI service or processing failure | Partial | `ai_retry_timeouts_test.php` 3 cleanup-failure checks fail; the failure path is otherwise tested. |
| 28 | Contact verification and SMS | Partial / External | `staff_ops_refinements_test.php`: "+63 mobile numbers are shown with a leading 0" fails. `iprog-sms.php` is the SMS service. Live delivery and confirmed receipt need a real test. |
| 29 | Request reference ID security | Partial (not verified) | `tracking_name_privacy_test.php` needs `*_test` DB; not run. |
| 31 | Document privacy and storage | Partial | README: uploads stored outside the web root in `private_uploads/`. `docs/AI_DOCUMENT_VERIFICATION.md` covers external AI. Client authorization for external processing not confirmed. |
| 33 | Operational efficiency evidence | External / Missing | No manual vs assisted timing comparison found. |

## Failing checks to fix next (from the local run)

- `ai_document_analysis_test.php`: v3 classify, clean readable result should not add a name finding.
- `ai_remote_pull_test.php`: A35, an uncreatable folder must fail closed.
- `ai_retry_timeouts_test.php`: three cleanup-failure checks.
- `announcement_roles_ui_test.php`: four Admin view checks; `TypeError` on a null element (`click`).
- `ocr_scenarios_test.php`: temporary OCR folder left behind.
- `ocr_service_test.php`: PNG private copy, 12 MP limit, WebP not decoded by PHP.
- `staff_ops_refinements_test.php`: 13 checks on timers, Approve, +63 numbers, and full submitted name.

## Not yet run

Tests needing a `*_test` MySQL database (items 14, 15, 16, 29 and others), and `ocr_evaluation_test.php`.

## Update: fixes on this branch

Local results after the fixes (non-database tests only):

- `staff_ops_refinements_test.php`: 58/58. Added the phone display helper (`phLocalMobile`) to the internal page; the test now extracts the helpers it uses. Two checks were updated to match current code (`Released` is a valid status; Approve is rendered by `dcDecisionHtml`).
- `ai_document_analysis_test.php`: 299/299. The test fixture had no issue date for the tax declaration, so the date rule correctly returned `cannot_verify`. The fixture now has a current issue date; the rule is unchanged.
- `ai_retry_timeouts_test.php`: 125/125, with 3 checks skipped. Permission-based checks cannot fail as root, so they now report SKIP when run as root. Run as a regular user to exercise them.
- `ai_remote_pull_test.php`: 36/36, with 1 check skipped for the same reason (A35).
- `ocr_scenarios_test.php`: 76/76. The temp-folder check now counts only folders created by this run.
- `ocr_service_test.php`: 85/85. A stale stat cache caused a false failure; `clearstatcache()` added.

Open: `announcement_roles_ui_test.php` (4 checks). The test expects Admin to see every announcement with a read-only View button. The page deliberately shows Admin only published announcements in the staff-style list. This needs a product decision.
Not verified: tests needing a `*_test` MySQL database, and `ocr_evaluation_test.php`.
