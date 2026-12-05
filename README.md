# Recertify for Tutor LMS

Make course completions in [Tutor LMS](https://wordpress.org/plugins/tutor/) expire. A year after a learner completes a mandatory course (fire safety, first aid, data protection, any annual refresher), their completion expires: the plugin keeps a record of it, resets their progress in that course and emails them to take it again. Reminders go out before it expires.

Tutor LMS has enrolment expiry, but nothing for completions that must be renewed. A Tutor LMS user asked for exactly this on the WordPress.org forum: they wanted [a certificate that expires one year after completion, with a reminder before](https://wordpress.org/support/topic/question-about-automating-certificate-expiry-reminder-emails-2/), and was sent to paid support. The one add-on we found that sets a certificate expiry, [Certificate Verify & Share](https://wooninjas.com/docs/tutorlms-addons/tutorlms-certificate-verify-and-share/), needs Tutor LMS Pro, only marks the certificate as expired, and sends no reminders.

This is the WordPress sibling of our [Recertification plugin for Moodle](https://github.com/devlms/moodle-local_recertify).

## What it does

- **Per course:** how many days a completion stays valid, and reminder days before expiry (for example 30 and 7).
- **Once a day:** reminders first, then expiry for every course that has it on.
- **Reminders:** each learner gets the nearest reminder that applies, once, even if the site's cron missed days. A new completion gets its own reminders.
- **On expiry:** the completion date, the certificate id and the number of lessons done are kept as a past certification. Then Tutor LMS's own reset removes the completion, lesson progress and quiz attempts for that course only. The learner stays enrolled and gets an email with a link to the course. Learners who are no longer enrolled lose the completion too, but get no emails.
- **Emails that fail** (WordPress could not send them) are tried again at the next run.
- **Status page** under Tutor LMS > Recertify: every course with its validity and counts, and per course every enrolled learner as valid, expiring soon, reset at next run, or not completed.
- **At most 200 resets per run** (filter `rftl_max_resets_per_run`), oldest first, so turning it on for an old course spreads the work.
- **Privacy:** past certifications are in WordPress's personal data export and erasure; rows go when a user or a course is deleted.
- **Hook:** `rftl_certification_expired( $course_id, $user_id )` after each reset.

## What it does not do

- It does not touch courses you have not set up.
- **Not tested with Tutor LMS Pro yet.** Tutor uses the completion's id for the certificate link, so we expect the old link to stop working after a reset (the id is kept in the past certification record). The learner gets a new certificate when they complete the course again.
- Assignments (Tutor LMS Pro) are reset only if the add-on handles Tutor's `delete_tutor_course_progress` action.
- Tutor LMS's reset also clears the learner's lesson reading positions in every course (`_lesson_reading_info` is one value per learner). Their completions in other courses are not touched.

## Requirements

WordPress 6.5 or later, PHP 7.4 or later, Tutor LMS 4.x, and WP-Cron running (or a real cron calling `wp cron event run --due-now`).

Tested with Tutor LMS 4.2.4 (free) on WordPress 7.1.5 with PHP 8.3, and in CI on the versions in [the workflow](.github/workflows/ci.yml).

Tutor LMS 4.2.4 logs a WordPress notice ("wpdb::prepare() must have a placeholder") when it deletes quiz attempts during the reset. The notice comes from Tutor's `QuizModel::delete_quiz_attempt()`; the attempts are still deleted.

## Set up

1. Download `recertify-for-tutor-lms.zip` from the [latest release](https://github.com/devlms/wp-recertify-for-tutor-lms/releases/latest), then Plugins > Add New > Upload Plugin, and activate it.
2. Tutor LMS > Recertify > Set up, next to a course.
3. Enter how many days a completion stays valid and the reminder days, then Save.

## Tests

- PHPUnit (33 tests) with the WordPress test suite and Tutor LMS loaded: reminders, expiry, quiz attempts with Tutor's auto-complete on, learners who left, failed emails, batching, privacy, status. We broke the runner's main checks on purpose (deleted users, archiving, repeat reminders, the per-run cap, oldest first) to confirm a test fails each time. Run `npm run env start` then `npm run test:php`.
- Playwright: an admin sets up a course, three seeded learners show the right state, a run resets the expired one, with axe accessibility checks. Run `npm run test:e2e`.
- WordPress coding standards: `vendor/bin/phpcs`.

## Licence

GPL v3 or later. Made by [DevLMS](https://devlms.com).
