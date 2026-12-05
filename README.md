# Recertify for Tutor LMS

Make course completions in [Tutor LMS](https://wordpress.org/plugins/tutor/) expire. A year after a learner completes a mandatory course (fire safety, first aid, data protection, any annual refresher), their completion expires: the plugin keeps a record of it, resets their progress in that course and emails them to take it again. Reminders go out before it expires.

Tutor LMS has enrolment expiry, but nothing for completions that must be renewed. People ask for it: a Tutor LMS user on the WordPress.org forum wanted [a certificate that expires one year after completion, with a reminder before](https://wordpress.org/support/topic/question-about-automating-certificate-expiry-reminder-emails-2/), and was sent to paid support. The one add-on we found that sets a certificate expiry, [Certificate Verify & Share](https://wooninjas.com/docs/tutorlms-addons/tutorlms-certificate-verify-and-share/), needs Tutor LMS Pro, only marks the certificate as expired, and sends no reminders.

This is the WordPress sibling of our [Recertification plugin for Moodle](https://github.com/devlms/moodle-local_recertify).

## What it does

- **Per course:** how many days a completion stays valid, and reminder days before expiry (for example 30 and 7).
- **Once a day:** reminders first, then expiry for every course that has it on.
- **Reminders:** each learner gets the nearest reminder that applies, once, even if the site's cron missed days. A new completion gets its own reminders.
- **On expiry:** the completion date, the certificate id and the number of lessons done are kept as a past certification. Then Tutor LMS's own reset removes the completion, lesson progress and quiz attempts for that course only. The learner stays enrolled and gets an email with a link to the course.
- **Status page** under Tutor LMS > Recertify: every course with its validity and counts, and per course every enrolled learner as valid, expiring soon, reset at next run, or not completed.
- **At most 200 resets per run** (filter `rftl_max_resets_per_run`), oldest first, so turning it on for an old course spreads the work.
- **Privacy:** past certifications are in WordPress's personal data export and erasure; rows go when a user or a course is deleted.
- **Hook:** `rftl_certification_expired( $course_id, $user_id )` after each reset.

## What it does not do

- It does not touch courses you have not set up.
- Assignments (Tutor LMS Pro) are reset only if the add-on handles Tutor's `delete_tutor_course_progress` action.
- Tutor LMS's reset also clears the learner's lesson reading positions in every course (`_lesson_reading_info` is one value per learner). Their completions in other courses are not touched.

## Requirements

WordPress 6.5 or later, PHP 7.4 or later, Tutor LMS 4.x (free or Pro), and WP-Cron running (or a real cron calling `wp cron event run --due-now`).

## Set up

1. Install and activate the plugin.
2. Tutor LMS > Recertify > Set up, next to a course.
3. Enter how many days a completion stays valid and the reminder days, then Save.

## Tests

- PHPUnit with the WordPress test suite and Tutor LMS loaded: reminders, expiry, batching, privacy, status. Run `npm run env start` then `npm run test:php`.
- Playwright: an admin sets up a course, three seeded learners show the right state, a run resets the expired one, with axe accessibility checks. Run `npm run test:e2e`.
- WordPress coding standards: `vendor/bin/phpcs`.

## Licence

GPL v3 or later. Made by [DevLMS](https://devlms.com).
