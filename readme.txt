=== WP Mailster ===
Contributors: brandtoss, svelon
Tags: mailing list, listserv, discussion list, group communication, mailman alternative, group email
Tested up to: 6.3
Stable tag: 1.8.9.0
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

WP Mailster allows your users to be part of a group and communicate by email without having to log into a website.

== Description ==

<strong>True two-way group communication over email</strong>

Allow your users to be part of a group and communicate by email without having to log into a website.
Similar to programs like Mailman or Listserv this plugin allows you to run a discussion mailing list.

That means that every email sent to a central email address is forwarded to the rest of the members of the list.
When members reply to such emails [WP Mailster](https://wpmailster.com/?utm_source=wordpress.org&utm_medium=referral&utm_campaign=WPMST&utm_content=plugin+repo+description) again forwards them to the other list recipients.
Unlike newsletter plugins this allows true two-way communication via email.

Features include:

* group communication through email
* usable with any POP3/IMAP email account
* recipients can be managed in the WordPress admin area
* users can subscribe/unsubscribe through widgets on the website
* all WP users can be chosen as recipients, additional recipients can be stored (without having to create them as WP users)
* users can be organized in groups
* single users or whole groups can be added as recipients of a mailing list
* replies to mailing list messages can be forwarded to all recipients (or only the sender)
* email archive for browsing the mails
* full support of HTML emails and attachments
* custom headers and footers
* subject prefixes
* many [more features](https://wpmailster.com/feature-comparison/?utm_source=wordpress.org&utm_medium=referral&utm_campaign=WPMST&utm_content=plugin+repo+description)

> <strong>Note</strong>: This version of WP Mailster is FREE and limited in terms of number of lists and subscribers per list. Additional features such as captcha protection, double opt-in, email filtering, configurable event notifications, and many others are available in the <strong>[premium editions](https://wpmailster.com/pricing/?utm_source=wordpress.org&utm_medium=referral&utm_campaign=WPMST&utm_content=plugin+repo+description)</strong>.
>

== Frequently Asked Questions ==

= How do I send an email? =
When you want to use WP Mailster you don't need to browse to a website, login and do something to send the message there - you just use your favorite mail client.
Simply write an email to the mailing list's address - and nothing else. So use Gmail, Outlook, Thunderbird, a Webmailer, any way you like - just send it to the mailing list address you have setup in WP Mailster.

= Why take the emails so long to be delivered? How can I speed up sending?  =
WP Mailster is a part of WordPress which is a PHP based web application. That means: it can not act/run without being triggered and it can not run forever when triggered. This is a technical limitation coming from PHP, not from WP Mailster or WordPress.
Triggering means that somebody accesses the site. During the page load WP Mailster is handling the jobs to do (mail retrieving/sending). Thus mails can only be send/retrieved when somebody is browsing your site, otherwise the delivery is delayed or never done. As your site might not be browsed every few minutes 24×7 we recommend you to use a cronjob that opens the site periodically. We have a guide on our website on how to set that up.

= What are send errors?  =
The send errors are messages your email server is giving back to WP Mailster basically saying "I will not forward this message". Then WP Mailster sending for some time but eventually stops which is what you see happening.
The cause can be a lot of things, e.g. hitting send limits (per hour/day) or sending email with content that the server does not like.
You need to find out what your email servers are telling WP Mailster. Please follow our troubleshooting guide on our site.

== Screenshots ==

1. The dashboard provides an overview of the overall status (mailing list, #emails etc)
2. All emails (that are forwarded to the subscribers) are also stored in an email archive in the admin section
3. Mailing list settings, general settings
4. Mailing list settings, mailbox (incoming email)
5. Mailing list settings, mailbox: choose from some pre-configured servers or use your own (what most users do)
6. Mailing list settings, sender settings (outgoing email)
7. Mailing list settings, mail content
8. Mailing list settings, list behaviour
9. Manage your recipients (per list and/or via custom groups)
10. Add members to your list (both WP users and users outside WP are possible)

== Changelog ==

= 1.8.9 =
*Release Date - August 18th, 2023*

*   [Bug Fix] submitTxt parameter works again for subscribe/unsubscribe shortcodes
*   [Bug Fix] headerTxt parameter works again for subscribe/unsubscribe shortcodes
*   [Bug Fix] Fix error 1406 Data too long for column references_to
*   [Bug Fix] Fix WordPress database error: [Unknown column ‘published’ in ‘where clause’]
*   [Bug Fix] When emails get deleted, no empty folders remain (where the attachments were stored in before they were deleted)
*   [Bug Fix] Fix two bugs related to email digests that could prevent digests from being sent (Society & Enterprise edition)
*   [Bug Fix] Avoid warnings with PHP 8.2

= 1.8.8 =
*Release Date - June 6th, 2023*

*   [Bug Fix] When formatted HTML with very long lines are encountered, the automatic line splitting may run into issues. e.g. when formatted Text from Google Docs is copied into email body. This is now fixed.
*   [Bug Fix] Fix subscriber module problem with PHP 8.1/8.2
*   [Bug Fix] Anticipate problems with apostrophes and quotes characters being part of users' names and notes
*   [Bug Fix] Do not log to PHP error log during installation
*   [Bug Fix] Remove unneeded code, no need to require parse_ini_file function

= 1.8.7 =
*Release Date - March 29th, 2023*

*   [Feature] Add removeFromGroup option for unsubscribe forms to automatically remove a user from a user group when the user unsubscribes
*   [Improvement] Warn about system incompatibility issues (like missing PHP IMAP extensions)
*   [Improvement] Default order lists, users and names by name
*   [Bug Fix] Fix timezone issue for email received and forwarded timestamps
*   [Bug Fix] Fix for iPhone embedded images/fotos
*   [Bug Fix] Fix: date parts (like month names) are translated
*   [Bug Fix] User interface for adding mailing list(s) is now tabbed again
*   [Bug Fix] User interface (select list of group users) works correctly after new group was created
*   [Bug Fix] Avoid PHP warnings

= 1.8.6 =
*Release Date - February 8th, 2023*

*   [Bug Fix] Fix PHP include problem related to library Html2Text in free edition as well
*   [Bug Fix] Sender (SMTP) connection check feedback working again
*   [Bug Fix] Avoid some PHP warnings in PHP 8.x

= 1.8.5 =
*Release Date - February 2nd, 2023*

*   [Bug Fix] Email without TO recipient will not stop email(s) from being retrieved from mailing list inbox
*   [Bug Fix] Fix PHP include problem related to library Html2Text (and others)
*   [Bug Fix] The add2Group parameter works in the subscribe-shortcode
*   [Bug Fix] Ability to deal with charset collation differences (between WP users and WP Mailster database tables)
*   [Bug Fix] Avoid PHP warnings in PHP 8.1

= 1.8.4 =
*Release Date - January 9th, 2023*

*   [Improvement] Better warn about non-supported special characters in the mailing list password(s)
*   [Improvement] UI improvements (show attachment indicator in email archive, explain fwd errors/completed indicators)
*   [Improvement] Add list name in List-Subscribe / List-Unsubscribe headers (subject lines)
*   [Bug Fix] Fix issue when no iconv functionality is available for charset conversion
*   [Bug Fix] Fix PHP errors (PHP 8)
*   [Bug Fix] Saving WP user's lists/groups will not cause incorrect error message
*   [Bug Fix] Do not show current date/time in send timestamp column when sending was not done
*   [Bug Fix] Fix some language typos

= 1.8.3 =
*Release Date - October 20th, 2022*

*   [Improvement] For address mode = TO (single recipient per email), pre-fill email address in unsubscribe links
*   [Improvement] Stop using $_SESSION to avoid problems with WP health check etc.
*   [Improvement] Introduce various filters for altering the subscribe/unsubscribe endpoints headers, text and buttons
*   [Improvement] Introduce filter wpmailster_email_processing_attachment_default_filename to override default attachment filename (mst_no_filename) if needed
*   [Bug Fix] Subscribe and unsubscribe dialogs can now be translated
*   [Bug Fix] Fixed unsubscribe problem: when for one email address, there is a both a WordPress and a WP Mailster user, both get unsubscribed
*   [Bug Fix] License key can be saved in WP Mailster settings if ad-hoc check/validation fails
*   [Bug Fix] Change license backend callbacks to be executed server side (to avoid issues with CSP / Content Security Policy blocking in browsers)
*   [Bug Fix] Remove several PHP notices

= 1.8.2 =
*Release Date - August 23rd, 2022*

*   [Improvement] Store log file now in wp-content/uploads/wp-mailster directory to avoid problems on plugin updates/upgrades/downgrades
*   [Bug Fix] mst_emails shortcode's list ID (lid) filter works again
*   [Bug Fix] Goodbye/welcome messages were not sent in some situations where admin changed list memberships
*   [Bug Fix] Support special characters in passwords (slash, "/", was missing)

= 1.8.1 =
*Release Date - July 27th, 2022*

*   [Improvement] Update minimal system requirements to WP 5.3 (from 4.3) and PHP 5.6 (from 5.5)
*   [Bug Fix] Storing of attachments with long MIME subtypes (e.g. MS Office formats like docx format with: VND.OPENXMLFORMATS-OFFICEDOCUMENT.WORDPROCESSINGML.DOCUMENT) is supported and will not crash mail retrieving
*   [Bug Fix] Fix issues managing users with apostrophe in their names (like O'Neil)
*   [Bug Fix] Fix issues recording send events for users with apostrophe in their names
*   [Bug Fix] Omit PHP warnings like "DOMDocument::loadHTML(): Tag o:p invalid in Entity"
*   [Bug Fix] Fix issue with timestamps not taking WP timezone settings into account
*   [Bug Fix] A "mail not forwarded" event not being sent out (due to random reasons) will not stop handling of mailing list mails (not cause email loop)
*   [Bug Fix] Failure to open the log file will not crash the process



== Upgrade Notice ==
= 1.8.9 =
Subscribe/unsubscribe shortcode fixes, fix 1406 error, fix digests problems

= 1.8.8 =
Text from Google Docs (or other formatted HTML) in email body does not produce issues, fix subscriber module problem with PHP 8.1/8.2, three other fixes

= 1.8.7 =
Add removeFromGroup option for unsubscribe forms, warn about system issues, default ordering improved, 5+ bug fixes

= 1.8.6 =
Fix PHP include problem related to library Html2Text in free edition as well, sender connection check works again

= 1.8.5 =
Fix sending issues: emails without TO + library include issue, add2Group parameter works, deal with collation issues
