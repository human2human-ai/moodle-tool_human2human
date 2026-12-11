# Changelog

All notable changes to this plugin are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and versions follow
[Semantic Versioning](https://semver.org/).

## [Unreleased]

## [1.0.1] - 2026-12-11

### Fixed

- Pairing with the hosted Human2Human finishes again. Some 1.0.0 packages
  started pairing at `app.human2human.ai` while Human2Human registers its tool
  at `lti.human2human.ai`, so the pairing completed but the Human2Human page
  never found the tool: it stayed pending, out of the activity chooser, and the
  page kept saying the site was not registered. The default Registration URL is
  `https://lti.human2human.ai/lti/1.3/register/`, and the plugin now also
  recognises its tool by the Human2Human team the registration names, whatever
  host the tool launches from. A site that paired with an affected package
  finishes on its own after upgrading, even with an address saved under
  Advanced: open the Human2Human page or select **Check pairing**.

## [1.0.0] - 2026-10-09

### Added

- The privacy provider declares what reaches Human2Human when a participant
  opens an activity: user ID, username, ID number, full name, role, course,
  activity and language. It replaces the `null_provider`, which said the plugin
  sends nothing.

### Changed

- The plugin is stable rather than beta.
- Security problems can also be reported by email to security@human2human.ai.
- The pairing notice says each participant's name and username are sent, not
  only their name.
- The README lists everything a launch sends, including the username and ID
  number, instead of saying the name and email address are sent "only if the
  tool's privacy settings share them". Pairing sends the name but not the email
  address, and an administrator can change both under Manage tools.
- The README says activities open inside the course page, which they have done
  since 0.3.0.

## [0.3.0] - 2026-10-09

### Added

- **Unpair this site**: a small link on the Human2Human page once the site is
  paired. It says how many course activities stop working, asks for
  confirmation, and removes the tool so the site can pair again. If the tool
  was already gone, it says so instead of reporting success.
- While pairing, the Human2Human page says what to do in the Human2Human tab
  and offers **Check pairing** in case the page does not update on its own.

### Changed

- The page says "pair" rather than "connect" (**Pair with Human2Human**), since
  CONNECT is the name of a Human2Human activity type.
- Pairing finishes the setup on its own when Human2Human closes its tab, or
  when the administrator comes back to the page, so the page has two steps
  (Pair, Ready for teachers) instead of three. A **Finish pairing** button
  remains for when that does not happen.
- The settings Human2Human is set up with (activity chooser, activity
  selection, grade sync, participant names but not email addresses) are stated
  before **Pair with Human2Human**, which accepts them, instead of at the
  finish step.
- Activities open inside the course page, with the course navigation around
  them, instead of in a new window. Mobile apps and Safari still open them in a
  browser tab so the microphone works.

## [0.2.0] - 2026-10-09

### Added

- Connect Human2Human: one action that starts LTI 1.3 Dynamic Registration
  through Moodle core, so no URLs or identifiers are copied between the two
  sites. It uses the hosted Human2Human unless an address is set under the
  collapsed "Advanced: connect to a different Human2Human" section, offered
  before connecting; `admin/cli/cfg.php` can set it too. The address ignores
  surrounding whitespace and explains what a valid one looks like.
- Finish setup: activates the registered tool and adds it to the activity
  chooser, where a dynamically registered tool does not appear on its own. Also
  turns on activity selection (Deep Linking) and grade sync, launches in a new
  window, and sends each participant's name but not their email address.
- The Human2Human page shows the connection as three steps (Connect, Finish
  setup, Ready for teachers) in a branded, width-limited layout, with related
  pages beside it. It names the registration address only when it is not the
  hosted service.
- A Human2Human page under Plugins > Activity modules: which Human2Human team
  the site is connected to (or, for a tool registered without one, the tool and
  its address), whether it is ready for teachers, and every course activity
  that launches Human2Human, with a link back to the connection page.

### Changed

- The plugin is beta rather than alpha, and the admin page no longer carries an
  alpha warning.
- The Human2Human page requires "Configure site" (`moodle/site:config`). The
  `tool/human2human:configure` capability is gone: only holders of
  `moodle/site:config` could ever reach the page, and core's Dynamic
  Registration requires it too, so the Connect action dead-ended for anyone
  else.
- The admin page introduction describes what the page does instead of repeating
  the pricing, and the README documents installing and connecting.

### Fixed

- The Human2Human page reports it when the External tool activity (`mod_lti`) is
  disabled, rather than offering actions that cannot work.

## [0.1.0]

### Added

- Admin tool scaffold: Human2Human page under Site administration > Plugins >
  Admin tools, the `tool/human2human:configure` capability, and the privacy
  provider.
- CI with moodle-plugin-ci on Moodle 4.5 to 5.3, PostgreSQL, MySQL and MariaDB.
