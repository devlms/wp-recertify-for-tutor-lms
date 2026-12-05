=== Recertify for Tutor LMS ===
Tags: tutor lms, certificate, expiry, compliance, lms
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Course completions in Tutor LMS expire after a set number of days. Learners get reminders, then take the course again.

== Description ==

For courses people must renew: fire safety, first aid, data protection, any annual refresher.

* Per course: how many days a completion stays valid, and reminder days before expiry (for example 30 and 7).
* Once a day: each learner gets the nearest reminder that applies, once, even if cron missed days.
* On expiry: the completion date, certificate id and lessons done are kept as a past certification. Then Tutor LMS's own reset clears the completion, lesson progress and quiz attempts in that course. The learner stays enrolled and gets an email with a link to the course. Learners who left the course get no emails.
* Tutor LMS > Recertify shows every course, and per course each learner: valid, expiring soon, reset at next run, or not completed.
* At most 200 resets per run, oldest first (filter `rftl_max_resets_per_run`).
* Past certifications are included in WordPress personal data export and erasure.

Tested with Tutor LMS 4.2.4 (free). Not tested with Tutor LMS Pro yet: after a reset we expect the old certificate link to stop working, and the learner gets a new certificate when they complete the course again. Needs WP-Cron or a real cron job.

== Frequently Asked Questions ==

= Does it change courses I have not set up? =

No. Only courses with a number of days under Tutor LMS > Recertify.

= What is reset? =

What Tutor LMS's own "reset progress" removes for that course: the completion, completed lessons and quiz attempts. Add-ons that listen to Tutor's `delete_tutor_course_progress` action (such as Pro assignments) reset their part too. Tutor also clears the learner's lesson reading positions, which it stores once per learner.

= Can I change the emails? =

Use the `rftl_mail_subject` and `rftl_mail_body` filters, or translate the plugin.

== Changelog ==

= 0.1.0 =
* First release.
