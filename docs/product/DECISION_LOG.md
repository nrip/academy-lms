# Decision Log

| ID | Date | Decision | Status | Notes |
| --- | --- | --- | --- | --- |
| D1 | 2026-07-19 | Automated tests use PHPUnit. Constraint is an explicit reviewed semantic range compatible with PHP 8.4 at installation time; the Decision Log does not hard-code a PHPUnit major version. | Approved | Phase 0 |
| D2 | 2026-07-19 | Database migrations use Phinx, placed in Composer `require-dev`. | Approved | Phase 0 |
| D3 | 2026-07-19 | Coding standards: PHP-CS-Fixer; static analysis: PHPStan. | Approved | Phase 0 |
| D4 | 2026-07-19 | HTTP stack: Laminas Diactoros, Laminas HTTP Handler Runner, League Route, and PSR-15 contracts. No proprietary framework around them. Phase 0 uses `league/route` `^7.0` (stable) because `^5.1` conflicts with Phinx via `psr/simple-cache`. | Approved | Phase 0 |
| D5 | 2026-07-19 | PHP-DI is approved only for the composition root. Domain, Application, controller, service, and repository classes must not retrieve dependencies from the container. | Approved | Phase 0 |
| D6 | 2026-07-19 | `vlucas/phpdotenv` is approved for local development and CI only. Production must use environment variables or a secrets service directly. | Approved | Phase 0 |
| D7 | 2026-07-19 | Presentation uses plain PHP templates with central escaping helpers. | Approved | Phase 0 |
| D8 | 2026-07-19 | Frontend dependencies use npm with a committed `package-lock.json` and a controlled copy/build script. Phase 0 installs only Bootstrap and jQuery for the base layout. DataTables, Select2, and SweetAlert2 are loaded only by screens that need them (not in Phase 0). | Approved | Phase 0 |
| D9 | 2026-07-19 | Shared session and rate-limit store: configuration and contracts only in Phase 0. Implementation deferred until deployment architecture is approved. | Approved | Phase 0; closure options in `WP01_DECISION_NOTE.md` Decision A |
| D10 | 2026-07-19 | PHP namespace root is `Academy\`. | Approved | Phase 0 |
| D11 | 2026-07-19 | Phase 0 configures and validates Phinx only. Production `audit_log` schema is a separate reviewed work package. | Approved | Phase 0; delivered in logical WP-01 / PR WP-01A |
| DEP-1 | 2026-07-19 | Composer and npm dependencies must use explicit reviewed semantic-version constraints (no wildcards, `dev-main`, unbounded, or prerelease ranges). Commit `composer.lock` and `package-lock.json`. Run `composer audit` after install and resolve reported vulnerabilities before proceeding. | Approved | Phase 0 |
| ARCH-STATUS-1 | 2026-07-19 | Technical Architecture v1.1 status: “Approved for Phase 0 Foundation Build and Build Preparation. The broader functional build remains subject to the open decisions and conditional approvals identified in the SRS and Decision Log.” | Approved | Reconciles AGENTS.md and Architecture document |
| DOC-PATH-1 | 2026-07-19 | High-fidelity design artefacts live under `/docs/design/high-fidelity/` (not `hi-fidelity`). | Approved | Path naming |

## Vertical slice — Mode A admission journey

| ID | Date | Decision | Status | Notes |
| --- | --- | --- | --- | --- |
| VS-SCOPE-1 | 2026-07-19 | First production vertical slice constraints: Admission Mode A only; no waitlist; Razorpay only; no Course Admin builder UI (published seed only); Learner Dashboard only (Course Player deferred); Finance role included only for segregation-of-duties tests; published/locked CourseVersions remain immutable. | Approved | See `VERTICAL_SLICE_ROADMAP.md` |
| VS-WP-1 | 2026-07-19 | Logical build plan is seven work packages (WP-01…WP-07). WP-01 is one logical stage delivered as two separately reviewed PRs: WP-01A (`slice/wp01a-security-audit-foundation`) and WP-01B (`slice/wp01b-identity-rbac-mfa`). | Approved | Roadmap file is plan of record |
| VS-WP-01-SOD | 2026-07-19 | WP-01 must not create stub document routes or fake DocumentSubmission repositories for Finance tests. WP-01 tests permission matrix / policies only (Finance lacks document permissions). WP-03 adds real repository, signed-URL and HTTP Finance denial tests. | Approved | Amendment to roadmap |
| APP-DRAFT-1 | 2026-07-19 | Initial construction of an Application in Draft is an entity factory operation, not a state transition. After persistence, every status change goes through `ApplicationStateMachine`. Repositories never expose general `updateStatus()`. No temporary raw status-writing in WP-02. | Approved | Clarifies WP-02 |
| PAY-ATTEMPT-1 | 2026-07-19 | An Application may have multiple Payment records representing separate payment attempts. Only one net successful payable outcome may be accepted automatically. Any additional captured payment must enter reconciliation and must not create a second Enrolment. | Approved | Authoritative vs SRS “Payment-chain” wording until SRS revision |
| SM-ADDENDUM-1 | 2026-07-19 | `docs/product/STATE_MACHINE_ADDENDUM.md` is authoritative for DocumentSubmission transition detail (and related clarifications therein) until incorporated into a future formal SRS revision. Do not edit SRS v6.0 in place for these additions. | Approved | See also `SM-DOC-1` |
| VS-NOTIF-1 | 2026-07-19 | No separate notifications branch. Transactional notifications beyond identity OTP are part of WP-07 unless required earlier for OTP in WP-01B. | Approved | |
| VS-SM-FULL-1 | 2026-07-19 | When a state machine is introduced, implement and test the complete approved transition matrix, not only Mode A happy-path transitions. | Approved | |

## WP-01 prerequisite decisions

See [`WP01_DECISION_NOTE.md`](./WP01_DECISION_NOTE.md) for full text, requirements and review triggers.

| ID | Topic | Decision | Status |
| --- | --- | --- | --- |
| WP01-A | Shared session + rate-limit store | MySQL for both for the initial production architecture, **subject to load testing and review before horizontal scaling**. Rationale vs hybrid Redis rate-limit: avoid a second production datastore for the initial traffic profile; reduce operational/monitoring/failover complexity; retain review triggers for independent later migration of rate limiting to Redis. Separate session and rate-limit tables; indexed expiries; scheduled cleanup; hashed session identifiers; **atomic** counters only (`INSERT … ON DUPLICATE KEY UPDATE hit_count = hit_count + 1` or equivalent — no read-then-update in PHP); unique bucket/window keys; endpoint-specific failure behaviour; auth/OTP rate-limit failure behaviour documented and security reviewed. **Review triggers:** DB contention from session/rate-limit writes; transactional latency impact; session cleanup or lock contention across nodes; failure to meet approved NFR/load-test thresholds. | **Approved — Product Owner (Nrip Nihalani), 2026-07-19.** Technical Lead security/failure-behaviour sign-off: **Pending** |
| WP01-B | Email verification provider | Recommendation Amazon SES (B1) | **Pending** |
| WP01-C | Mobile verification | SMS OTP is **Preferred but Pending**. Production SMS implementation is **not** approved until provider, DLT setup, sender identity, template approvals, SLA, fallback and commercials are approved. Provider-neutral interface + fake/sandbox adapter allowed for development. Does not block WP-01A; **blocks WP-01B production completion**. | **Preferred / Pending** |
| WP01-D | TOTP package | `spomky-labs/otphp`, subject to compatible version pinning, licence and dependency review, `composer audit`, encrypted TOTP secrets, hashed single-use recovery codes, no secret/provisioning URI in logs, audited enrolment/reset/recovery use. | **Approved — Product Owner (Nrip Nihalani), 2026-07-19** (subject to listed conditions). Technical Lead implementation review: **Pending** |
| WP01-E | Reviewer object scope | Assignments may target Course, CourseVersion and/or Batch; active assignments combine as a **union**; **permission and object scope both required**. Course-level assignments must **not** automatically include future CourseVersions unless explicit `include_future_versions` is approved and enabled. Assignments support effective dates, revocation history, creator/revoker identity and audit events. | **Approved — Product Owner (Nrip Nihalani), 2026-07-19. Technical Lead schema review completed through WP-04 implementation review, 2026-07-23.** Both independent reviewers confirmed that the implemented dual-assignment schema matches the approved model; no schema correction was required. |
| WP01-F | Hosting / India region | AWS `ap-south-1` as primary production-region **working assumption**, subject to final infrastructure, backup, logging, residency and disaster-recovery approval. Region choice alone does **not** satisfy all compliance requirements. | **Approved (working assumption) — Product Owner (Nrip Nihalani), 2026-07-19.** Technical Lead / hosting final approval: **Pending** |
| WP01-G | Middleware order: RateLimit before CSRF | Application middleware retains **Session → Authentication → RateLimit → CSRF → Route Dispatch**. Rate limiting must apply to invalid-CSRF traffic as well as valid requests (reduces CSRF-token abuse as a throttle bypass). Implemented and security-reviewed in WP-01A; regression tests depend on this order. Route-level permission middleware continues to run only after League\Route match. Does not weaken CSRF validation on mutating requests. **Supersedes** Technical Architecture §5.2 ordering that listed CSRF before RateLimit. | **Approved — 2026-07-20.** Applies to WP-01A onward |
| SM-DOC-1 | DocumentSubmission modelling | Business `status` and malware `scan_status` are separate. Resubmission creates a **new** DocumentSubmission row; prior row immutable and marked **Superseded**. Current row enforced via nullable `current_marker` (`1` = current, `NULL` = historical) and `UNIQUE (application_id, requirement_id, current_marker)`. Resubmission transaction: `SELECT … FOR UPDATE` → supersede + clear marker → insert new current → audit/outbox → commit; unique constraint is final concurrency defence. Stuck `scan_status = pending` beyond SLA: alert + retry; never queue as clean; exhausted retries need manual ops. Details in `STATE_MACHINE_ADDENDUM.md`. | **Approved** |
| SRS-V61-1 | SRS consolidation checkpoint | Before WP-06 begins, approved functional amendments affecting Admissions, DocumentSubmission, Payments and Reviewer Scope must be consolidated into **SRS v6.1**. | **Recorded.** Owner: Product Owner **Nrip Nihalani**. Technical validation: **Technical Lead**. |

**WP-01A may start** with WP01-A and WP01-F Product Owner approvals (satisfied); Technical Lead pending items do not block planning but must be closed during WP-01A implementation review.  
**WP-01B may start** after WP-01A is merged and WP01-D, WP01-E Product Owner approvals (satisfied); WP01-B email provider remains Pending. The WP01-E Technical Lead schema review was completed through the WP-04 implementation review on 2026-07-23. The WP01-D TOTP implementation review remains Pending unless separately closed.

**WP-01B production completion** additionally requires WP01-C production SMS pack (or Product-approved interim — not default).  
**WP-06 may start** only after `SRS-V61-1` consolidation into SRS v6.1.

## Human approval record (Product Owner)

| Decision IDs | Approver | Date | Notes |
| --- | --- | --- | --- |
| WP01-A, WP01-D, WP01-E, WP01-F | **Nrip Nihalani** (Product Owner) | 2026-07-19 | Product approval recorded. Where separate Technical Lead approval remains required, status is **Pending** (not implied complete). |


## Technical review record

| Decision ID | Review completed through | Date | Outcome |
| --- | --- | --- | --- |
| WP01-E | WP-04 Reviewer Verification implementation review; independently reviewed by Claude and Qwen | 2026-07-23 | Approved. The implemented `reviewer_scope_assignments` and `application_review_assignments` model matches the Product Owner-approved reviewer object-scope design. No schema correction required. |

Recorded at Phase 0 install time on `foundation/repository-scaffold`. Constraints remain the reviewed ranges in `composer.json` / `package.json`; lockfiles are authoritative.

### Composer (direct)

| Package | Installed version | Constraint |
| --- | --- | --- |
| laminas/laminas-diactoros | 3.8.0 | ^3.5 |
| laminas/laminas-httphandlerrunner | 2.13.0 | ^2.11 |
| league/route | 7.0.0 | ^7.0 |
| monolog/monolog | 3.10.0 | ^3.8 |
| php-di/php-di | 7.1.1 | ^7.0 |
| psr/container | 2.0.2 | ^2.0 |
| psr/http-server-handler | 1.0.2 | ^1.0 |
| psr/http-server-middleware | 1.0.2 | ^1.0 |
| psr/log | 3.0.2 | ^3.0 |
| vlucas/phpdotenv | 5.6.4 | ^5.6 |
| friendsofphp/php-cs-fixer | 3.95.15 | ^3.75 (require-dev) |
| phpstan/phpstan | 2.2.5 | ^2.1 (require-dev) |
| phpunit/phpunit | 11.5.56 | ^11.5 (require-dev) |
| robmorgan/phinx | 0.16.12 | ^0.16 (require-dev) |

### npm

| Package | Installed version | package.json pin |
| --- | --- | --- |
| bootstrap | 5.3.3 | 5.3.3 |
| jquery | 3.7.1 | 3.7.1 |

## Learning media — video storage

| ID | Date | Decision | Status | Notes |
| --- | --- | --- | --- | --- |
| LX-VID-STORAGE-1 | 2026-09-13 | Course video files are **not** self-hosted on the application server and are **not** served from `public/`. Immediate learner video is YouTube/Vimeo embed and external HTTPS links only, with provider validation. Uploaded or “locally hosted” video is deferred until a later Decision Log choice of **Mux**, **Cloudflare Stream**, or private object storage with short-lived playback URLs (10–15 minutes). No HTML5 upload player, no VPS transcode, and no public video URLs in the current pack. Learning PDFs are not public files either: they use the existing `ObjectStorage` port and signed URLs. Production-like environments that lack a private storage driver stay unconfigured — they must not fall back to a world-readable path. | **Superseded in part by LX-VID-STORAGE-2** | The no-public-file and no-VPS-transcode rules still stand. The “uploads deferred” sentence does not. |
| LX-VID-STORAGE-2 | 2026-09-13 | This content-media pack is a **production** build, not an MVP deferral. In scope: text, rich text, PDF, video embed, video link, **video upload**, **podcast**, **audio upload**, live session (Google Meet, Zoom, Teams, or other HTTPS join URL), and existing quiz. Uploaded video, audio, and learning PDFs use the `ObjectStorage` port. Learner playback is a short-lived signed URL (10–15 minutes) into an in-page HTML5 player (progressive download of the original file). **Not in this pack:** transcoding, adaptive streaming, HLS/DASH, a video optimisation pipeline, Mux, and Cloudflare Stream. | **Approved — Product Owner (Nrip Nihalani), 2026-09-13.** Local-vs-S3 clause superseded by LX-VID-STORAGE-3. | Supersedes the upload deferral in LX-VID-STORAGE-1. Does not change Course → Module → ContentItem, CourseVersion immutability, completion rules, or the notification outbox. |
| LX-VID-STORAGE-3 | 2026-09-13 | Uploads are **included**. Learning media must support **both** private local object storage **and** a private S3 bucket, selected by configuration (`local` or `s3`). Neither writes to `public/` or returns a permanent URL. Local is a supported backend, not a non-production-only fallback. Credential-document storage rules are unchanged: Finance still cannot read document objects, and the document driver is not silently switched to local because learning media uses local. | **Approved — Product Owner (Nrip Nihalani), 2026-09-13** | Corrects the “S3 only / local forbidden in production” reading of LX-VID-STORAGE-2. Plan: `CONTENT_MEDIA_IMPLEMENTATION_PLAN.md`. |
| LX-LEARN-POLISH-1 | 2026-09-13 | Learning PDFs open in an in-LMS PDF.js viewer. The file stays in private storage. The viewer loads a same-origin stream issued only after the existing enrolment and release checks. Download remains the existing short-lived signed URL under `learning.content.access`. No annotation, highlight, collaboration, or edit tools. Upload caps are configuration-driven: PDF 100 MB, audio 100 MB, video 500 MB (`LEARNING_MEDIA_PDF_MAX_BYTES`, `LEARNING_MEDIA_AUDIO_MAX_BYTES`, `LEARNING_MEDIA_VIDEO_MAX_BYTES`). | **Approved — Product Owner (Nrip Nihalani), 2026-09-13** | Confirms the lecture-video cap that LX-VID-STORAGE left open. Does not change enrolment, completion, certificates, payments, or storage architecture. |

## Demo playground

| ID | Date | Decision | Status | Notes |
| --- | --- | --- | --- | --- |
| DEMO-MODE-1 | 2026-09-14 | One Hetzner host, one academy, no tenant, no second sandbox. Facilitated showcase and self-service authoring share that host. Demo registration uses the existing Register flow. After email verification on the demo host only, the existing Course Admin role is assigned in addition to Applicant. Verification mail is delivered to the address entered, from a demo-only sender. Production registration, roles, mail, payment, and storage are unchanged. | **Approved — Product Owner (Nrip Nihalani), 2026-09-14.** Not implemented. | Full text: [`DEMO_MODE_DECISION.md`](./DEMO_MODE_DECISION.md). Does not amend SRS state machines, CourseVersion immutability, or `LX-LEARN-POLISH-1` production caps. |

## Learning Q&A (RC2 Slice 1)

| ID | Date | Decision | Status | Notes |
| --- | --- | --- | --- | --- |
| LX-QA-1 | 2026-09-15 | Learning Q&A is in scope for RC2 Slice 1 as a private, asynchronous lesson question between a learner and course-scoped faculty. It is not a forum, not real-time chat, not peer discussion, and not a SupportTicket (`REQ-SUP-*`). Customer language is **Ask a question** / **Response**. | **Approved — Product Owner (Nrip Nihalani), 2026-09-15** | Design: [`LEARNING_QA_DESIGN.md`](./LEARNING_QA_DESIGN.md). Satisfies the “queries” intent in `REQ-DASH-FAC-1` without collapsing into support tickets. |
| LX-QA-2 | 2026-09-15 | Who may respond: Course Admin with active course-admin scope on the question’s course (the same assignment Faculty home already uses). No new Faculty role. Credential Reviewer and Finance must not receive respond or view-scoped permissions. Super Admin still needs object scope. | **Approved — Product Owner (Nrip Nihalani), 2026-09-15** | Permissions: `learning.question.create_own`, `learning.question.view_own`, `learning.question.respond`, `learning.question.view_scoped`. |
| LX-QA-3 | 2026-09-15 | Thread shape: one learner question body (no learner replies). Faculty may post **multiple responses** over time. First faculty response moves status `open` → `answered`. Learner or faculty may `close`. No reopen; a new need is a new question. Character cap 2 000 plain text. No attachments. | **Approved — Product Owner (Nrip Nihalani), 2026-09-15** | Schema stores lesson/course/batch context on every question row. |
| LX-QA-4 | 2026-09-15 | Notifications reuse the existing transactional outbox pipe. `learning.question.asked` emails each scoped Course Admin (deep link; no full clinical body in email). `learning.question.responded` emails the learner and writes one inbox row after a successful send. No faculty in-app inbox in this slice. No mail on close-without-response. | **Approved — Product Owner (Nrip Nihalani), 2026-09-15** | Idempotency: asked per question+recipient; responded per question+response. |

## Learning Q&A audiences, academy inbox, forum, unread UX (Dec 2026)

| ID | Date | Decision | Status | Notes |
| --- | --- | --- | --- | --- |
| LX-QA-5 | 2026-12-06 | “Ask a question” gains an **audience** selector on the post screen: **instructor** (existing private learner↔scoped Course Admin), **classmates** (course peer Q&A), **academy** (private learner↔designated academy staff). UI must show who can see and reply for the selected audience. Customer language remains **Ask a question** / **Response**. Not real-time chat. | **Approved — Product Owner (Nrip Nihalani), 2026-12-06** | Extends `LX-QA-1` without collapsing into SupportTicket. Design addendum: [`COMMUNITY_QA_FORUM_PLAN.md`](./COMMUNITY_QA_FORUM_PLAN.md). |
| LX-QA-6 | 2026-12-06 | **Classmates** audience: visible to learners with any Active enrolment on the **same course** (any batch / edition of that course) plus Course Admins with scope on that course. Peers may reply. Instructor/Course Admin replies are labelled. The asker may mark **one** helpful response. Searchable within the course. Finance and Credential Reviewer remain excluded. | **Approved — Product Owner (Nrip Nihalani), 2026-12-06** | Scope = course identity (`course_id`), not batch-only. |
| LX-QA-7 | 2026-12-06 | **Ask the academy** is a **private Q&A thread** (learner + designated academy staff shared inbox), for enrolment, schedule, certificate, and payment **questions**. It is **not** SRS SupportTicket (`REQ-SUP-*`) in this phase — no SLA/escalation/internal-notes product. Staff responders: Super Admin initially (Support Executive role may be added later without changing the audience model). Finance and Credential Reviewer cannot view or reply. Full SupportTicket remains a separate future build. | **Approved — Product Owner (Nrip Nihalani), 2026-12-06** | Keeps helpdesk SLAs out of v1 while giving learners a clear “academy” channel. |
| COM-FORUM-1 | 2026-12-06 | An **in-LMS Community Forum** is approved for logged-in academy users (not guests). Members may start topics, reply, and follow threads. Moderators (Super Admin; Course Admin may moderate course-tagged topics if scoped) may pin, lock, and review reported posts. Forum is academy-wide; course tags are optional metadata, not enrolment gates. This **supersedes** the Learning Experience Roadmap guidance that a forum must stay out of the repository / external-only — external forum SSO remains optional later, not required for this build. | **Approved — Product Owner (Nrip Nihalani), 2026-12-06** | Plan: [`COMMUNITY_QA_FORUM_PLAN.md`](./COMMUNITY_QA_FORUM_PLAN.md). No Finance/Reviewer moderation or content access. |
| NOTIF-QA-UX-1 | 2026-12-06 | Unread Q&A / forum reply notifications must surface on the **post-login learner dashboard** and via a **header notification control** (badge + link into the existing notifications inbox). Reuse the transactional outbox → inbox pipe; do not invent a second messaging system. | **Approved — Product Owner (Nrip Nihalani), 2026-12-06** | Extends learner discoverability of existing `learning.question.responded` and new reply events. |

## RC2 product experience (Wave A)

| ID | Date | Decision | Status | Notes |
| --- | --- | --- | --- | --- |
| PX-ONBOARD-1 | 2026-09-17 | Registration remains email + mobile + password + legal acceptances only. Professional and qualification fields are never required at signup. After email verification, present a welcoming next-steps page (sign in, optional mobile verify, browse courses). After first full login, the learner dashboard may show a **skippable** soft prompt to add first name / preferred display name via existing profile screens. Soft prompts never block browsing, applying, or learning. | **Approved — Product Owner (Nrip Nihalani), 2026-09-17** | Plan: [`RC2_PRODUCT_EXPERIENCE_ENHANCEMENT_PLAN.md`](./RC2_PRODUCT_EXPERIENCE_ENHANCEMENT_PLAN.md). No new tables. Apply-time profile completeness gates are unchanged. |
| PX-TERM-1 | 2026-09-17 | Customer-facing UI language is **Course**, **Chapter**, **Lesson**, **Quiz**, **Edition**, **Batch**. Storage and code identifiers remain `Course` / `Module` / `ContentItem` / `CourseVersion` / `Batch`. Prefer **Batch** over Cohort in Wave A. Do not rename database tables or URL path segments (`/versions/`, `/modules/`) in this wave. | **Approved — Product Owner (Nrip Nihalani), 2026-09-17** | Terminology pass is presentation-only. |
| PX-BRAND-1 | 2026-09-17 | Academy branding remains **single-deployment / env-driven** via existing `AcademyBranding` (`ACADEMY_NAME`, logo URL, primary colour, support email, certificate issuer). Wave D is a **foundation only**: apply branding consistently across homepage, auth, emails, and certificates; remove hardcoded “Academy” copy where the brand name should appear. No multi-tenancy, tenant table, workspace model, or logo-upload admin in this wave. A future Super Admin branding settings screen may be approved separately and must still store one academy identity per deployment. | **Approved — Product Owner (Nrip Nihalani), 2026-09-17** | Plan: [`RC2_PRODUCT_EXPERIENCE_ENHANCEMENT_PLAN.md`](./RC2_PRODUCT_EXPERIENCE_ENHANCEMENT_PLAN.md). |
| PX-PREVIEW-1 | 2026-09-17 | Course Admin **Preview as learner** is a read-only outline preview of an edition’s chapters and lessons under existing `course.view_assigned` + object scope. It does **not** create a synthetic Enrolment, does not write `content_progress`, and does not bypass CourseVersion immutability. Locked editions remain viewable in preview; draft editions may be previewed by scoped admins. | **Approved — Product Owner (Nrip Nihalani), 2026-09-17** | Wave C. |
| PX-ANALYTICS-1 | 2026-09-18 | Course Admin / Faculty operational analytics are **scoped aggregates** from existing enrolments, content progress, certificates, assessments, Q&A, and audit/activity sources. **No payment amounts or revenue** on Course Admin or Faculty dashboards (Finance SoD). No new analytics event pipeline or warehouse. Course analytics reuse `course.view_assigned` + object scope. | **Approved — Product Owner (Nrip Nihalani), 2026-09-18** | Wave E. |
| PX-NOTES-1 | 2026-09-18 | Learner **bookmarks** and **private lesson notes** are learner-owned, enrolment-scoped rows. They never affect completion, release, certificates, or Q&A. Notes are plain text only (no annotations/highlights/collaboration). Finance and Credential Reviewer must not read note bodies. Audit may record create/update/delete without storing note body. Permissions: `learning.bookmark.manage_own`, `learning.note.manage_own`. | **Approved — Product Owner (Nrip Nihalani), 2026-09-18** | Wave F. |
| PX-GOALS-1 | 2026-09-18 | Learner **goals** are optional, enrolment-scoped, learner-owned planning aids (e.g. target completion date + short label). They do not unlock content, alter `content_progress`, or affect certificates. Permission: `learning.goal.manage_own`. No gamification, streaks, or social sharing. | **Approved — Product Owner (Nrip Nihalani), 2026-09-18** | Wave F. |

## Staff broadcast messages (Dec 2026)

| ID | Date | Decision | Status | Notes |
| --- | --- | --- | --- | --- |
| ADMIN-MSG-1 | 2026-12-15 | Super Admin and Course Admin may compose a message to (a) all active learners, or (b) learners with an active/scheduled enrolment on a selected course (Course Admin: assigned courses only). Delivery = email + learner in-app inbox via existing outbox/`notification:deliver`. Free-text subject/body with length limits; no attachments in v1. Every send audited. Finance and Credential Reviewer cannot access. Not SupportTicket and not Q&A. | **Approved — Product Owner (Nrip Nihalani), 2026-12-15** | Satisfies PRD faculty “Post announcements” / SRS `REQ-DASH-FAC-1` announcements intent for Course Admin + Super Admin compose. |

## Application re-apply after terminal rejection (Dec 2026)

| ID | Date | Decision | Status | Notes |
| --- | --- | --- | --- | --- |
| APP-REAPPLY-1 | 2026-12-15 | After an Application reaches a **terminal non-admit** status (`rejected`, `withdrawn`, or `expired`), the same learner may create a **new** Application for the same batch. The prior row remains for audit. **Admitted** and all in-flight statuses still block a second application for that batch. The Rejected state machine is unchanged (no reopen to Draft). Clarifies Mode A wording “resubmit or withdraw” vs document correction in §7.3. | **Approved — Product Owner (Nrip Nihalani), 2026-12-15** | Replaces hard `UNIQUE(user_id,batch_id)` with uniqueness only while the slot is active. |

## Reviewer document decisions and application correction (Dec 2026)

| ID | Date | Decision | Status | Notes |
| --- | --- | --- | --- | --- |
| REV-RESUB-1 | 2026-12-16 | After any reviewer **per-document** decision (verify, reject, request resubmission), if the Application is `under_review`, **no** current document is still `under_review`, and **at least one** current document is `rejected` or `resubmission_requested`, the Application moves to `resubmission_requested` in the same transaction (existing `under_review → resubmission_requested` edge; no state machine change). The learner is notified with the existing correction-requested event, and audit records are written as for an application-level correction request. The application-level "Request correction" action is unchanged; once the Application has moved it returns the existing "correction in progress" conflict. | **Approved — Product Owner (Nrip Nihalani), 2026-12-16** | Fixes a dead end (applications 20 and 22) where per-document resubmission left the Application `under_review` and the learner unable to re-upload. A document still scanning does not hold the Application back. |

## Catalogue page authoring (Dec 2026)

| ID | Date | Decision | Status | Notes |
| --- | --- | --- | --- | --- |
| CAT-PAGE-1 | 2026-12-14 | Each **CourseVersion** has a catalogue page layout that **starts from the default G-02 sections** (hero, overview, objectives, audience, syllabus, faculty, eligibility, documents, FAQ, batches). Course Admins may **add, remove and reorder** those sections and add **custom rich-text sections**. Markup is the existing RestrictedHtmlSanitiser allow-list (not raw HTML, not a third-party page-builder library). Layout JSON and faculty JSON live on the edition, clone with Version N+1, and are immutable when the edition is locked. Faculty names also appear on catalogue cards. Payment/refund policy fields are **not** added in this slice. | **Approved — Product Owner (Nrip Nihalani), 2026-12-14** | Satisfies “design the catalogue page per edition starting with the default.” No new permission. Public Apply still uses existing batch availability rules. |

## Time-released chapters and multi-channel notices (Dec 2026)

| ID | Date | Decision | Status | Notes |
| --- | --- | --- | --- | --- |
| MOD-RELEASE-DAYS-1 | 2026-12-03 | Adds the SRS `REQ-MOD-3` rule "N days after enrolment activation" as release rule `days_after_start`, with a chapter-level `release_day` (1–3650). **Day 1 is the calendar day the learner's access starts** (`enrolments.activated_at`), so day 31 opens 30 days later, at local midnight in `COURSE_DAY_TIMEZONE` (default `Asia/Kolkata`). The rule is **purely time-based**: completing earlier chapters does not open it early, and not completing them does not hold it back once the day arrives. Lessons inside an open chapter still unlock in order. The rule fails closed (locked) when the start date is unknown. Chapters are configured per CourseVersion, so a published edition stays immutable and changes need Edition N+1. No state machine, enrolment, payment or certificate rule changes. | **Approved — Product Owner (Nrip Nihalani), 2026-12-03** (request: fixed per-module unlock days, e.g. 6 chapters on day 1, 31, 62…) | Not covered: fixed calendar date and manual release (still open in `REQ-MOD-3`); "new chapter unlocked" notification (`REQ-NOTIF-1`); an end-of-course date cap. If a timed chapter is followed by a `sequential` one, the sequential chapter still waits for every earlier chapter to be complete. |
| NOTIF-MULTI-1 | 2026-12-03 | Transactional notices (the same outbox events as email) may also go out by **SMS** and **WhatsApp** in addition to email. Email is always on. SMS and WhatsApp are **opt-in per deployment** through `NOTIFICATION_TRANSACTIONAL_CHANNELS` (default empty). WhatsApp uses the **official WhatsApp Business Platform** (Meta Cloud API) with Meta-approved templates. **WhatsApp Web / browser automation and unofficial gateways are not permitted** (Meta terms; account-ban risk). There is no free-form administrator-to-learner WhatsApp or SMS messaging. Only these events are sent off email: application approved (payment pending), payment successful, payment failed, application admitted, certificate issued, correction requested. Application rejection and Q&A events stay email-only. | **Approved — Product Owner (Nrip Nihalani), 2026-12-03** (channel, transactional-only flow and email+SMS+WhatsApp scope chosen by the Product Owner). The six-event list is a build-time proposal pending confirmation. | Design and Meta template bodies: [`/docs/technical/NOTIFICATION_CHANNELS.md`](../technical/NOTIFICATION_CHANNELS.md). One `notification_deliveries` row per channel, reusing the existing idempotency key, retry, dead-letter and audit rules. SMS/WhatsApp failure never blocks the email. |
| NOTIF-MULTI-2 | 2026-12-03 | **Open — blocks production enablement of SMS and WhatsApp.** (a) Learner consent/opt-in: Meta requires an explicit opt-in for business-initiated WhatsApp messages, and DPDP-style consent applies to SMS. Registration does not capture it today; the product must decide where it is captured (registration checkbox, profile preference, or both) and whether a learner can opt out per channel. (b) SMS provider and India DLT registration (`WP01-C`) are not decided, so only a `recording` SMS adapter exists. The SMS channel cannot be switched on in staging or production until a provider adapter ships. (c) Meta WhatsApp Business account, verified business, phone number and approved templates. | **Pending** | Until closed, keep `NOTIFICATION_TRANSACTIONAL_CHANNELS` empty on staging and production. |
