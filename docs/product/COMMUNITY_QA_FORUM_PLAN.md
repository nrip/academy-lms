# Community Q&A + Forum — implementation plan

**Status:** Decision Log approved (`LX-QA-5`…`7`, `COM-FORUM-1`, `NOTIF-QA-UX-1`); Slices A–D shipped.  
**Date:** 2026-12-06  
**Authority:** SRS v6.1 wins on conflict for Application/Payment/Enrolment/CourseVersion. This plan extends Learning Q&A and adds an in-LMS forum per Decision Log. SupportTicket (`REQ-SUP-*`) remains out of this build.  
**Related:** [`LEARNING_QA_DESIGN.md`](./LEARNING_QA_DESIGN.md), [`DECISION_LOG.md`](./DECISION_LOG.md)

---

## Product summary

| Student action | Visibility / replies | Surface |
|---|---|---|
| Ask the instructor | Asker + scoped Course Admin(s) | Lesson player; faculty unanswered queue |
| Ask classmates | Active enrolments on same **course** + scoped instructors | Lesson/course Q&A; searchable |
| Ask the academy | Asker + Super Admin staff inbox | Player or account help entry; staff shared queue |
| Start a forum thread | Logged-in users (not Finance/Reviewer content) | **Community** in main nav |

Shared idea: **thread + replies**. Instructor/staff replies are labelled. Asker may mark one helpful response on classmates threads.

Unread replies: dashboard “Responses for you” + header notification badge → existing `/notifications`.

---

## Hard exclusions (SoD)

- Finance Administrator: no Q&A bodies, no forum posts, no signed-doc leakage via these features.
- Credential Reviewer: same — no Q&A/forum content access.
- No change to Application/Payment/Enrolment/CourseVersion state machines.
- Published CourseVersion immutability unchanged (Q&A/forum rows are not CourseVersion config).

---

## Build slices (approve before coding each)

### Slice A — Unread surfacing (`NOTIF-QA-UX-1`) — implemented 2026-12-06
**Shipped:** dashboard “Responses for you” + Action needed for unread `learning.question.responded`; header **Updates** badge with unread count; deep links from inbox rows.  
**DB:** none (reuse inbox).  
**Acceptance:** After login, unread Q&A responses appear on dashboard; header shows unread count; click opens `/notifications` or the notification deep link.

### Slice B — Audience selector + lesson prior threads (`LX-QA-5` partial) — implemented 2026-12-06
**DB:** `learning_questions.audience` (`instructor` default; `classmates`; `academy`).  
**UI:** Ask form audience radios with live visibility copy; lesson page lists own private/academy threads plus classmates threads for the same course lesson.  
**Acceptance:** Choosing classmates shows “Visible to students and instructors in this course.” Duplicate-prevention by seeing existing lesson threads first. Academy asker-only until Slice D staff inbox; faculty queue excludes academy.

### Slice C — Classmates Q&A (`LX-QA-6`) — implemented 2026-12-06
**DB:** `learning_question_responses.author_role` (`instructor`|`classmate`); `learning_questions.helpful_response_id`; permissions `learning.question.reply_course`, `learning.question.mark_helpful_own`.  
**Rules:** Active enrolment on same `course_id` required to reply; asker cannot peer-reply own thread; instructors labelled; one helpful mark by asker; `learning.question.peer_replied` inbox/mail.  
**Acceptance:** Peer can answer; asker marks helpful; Finance/Reviewer 403.

### Slice D — Ask the academy (`LX-QA-7`) — implemented 2026-12-07
**DB:** `learning_questions.category` (enrolment/schedule/certificate/payment); permission `learning.question.respond_academy` (Super Admin).  
**UI:** Topic selector when Ask the academy; staff inbox `/admin/academy-questions` (no SLA); `learning.question.academy_replied` to asker.  
**Acceptance:** Private to asker + staff; categories as display tags only; not SupportTicket; Finance/Reviewer 403.

### Slice E — Community Forum (`COM-FORUM-1`)
**DB:** `forum_threads`, `forum_posts`, `forum_follows`, `forum_reports` (names finalised in WP).  
**Nav:** Community for authenticated non-Finance/Reviewer users.  
**Moderation:** pin, lock, review reports (Super Admin).  
**Acceptance:** Start topic, reply, follow; pin/lock/report; SoD exclusions enforced at repository layer.

---

## Notification events (additive)

| Event | Inbox | Notes |
|---|---|---|
| Existing `learning.question.responded` | Yes | Surface on dashboard + badge |
| `learning.question.peer_replied` | Yes | Classmates |
| `learning.question.academy_replied` | Yes | Academy staff |
| `forum.post.replied` (followed threads) | Yes | Forum follow |

Email: deep link + titles; **not** full clinical/body text in mail (same as `LX-QA-4`).

---

## Out of scope (this programme)

- Real-time chat / websockets / typing  
- Full SRS SupportTicket SLA/escalation/internal notes  
- Attachments (unless a later Decision Log entry)  
- External Discourse/Circle SSO (optional later)  
- Finance/Reviewer participation  

---

## Approval gate

Do not start migrations until the Product Owner approves **Slice A** (or a named slice) as the next work package.
