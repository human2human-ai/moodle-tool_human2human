<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace tool_human2human\local;

/**
 * Tests for the mod_lti adapter.
 *
 * This is the class that reaches into mod_lti, so these tests are the early
 * warning when its internals change on a supported branch.
 *
 * @package     tool_human2human
 * @copyright   2026 eduNEXT {@link https://www.edunext.co}
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \tool_human2human\local\lti_adapter
 */
final class lti_adapter_test extends \advanced_testcase {
    /** @var string A Human2Human that is not the hosted default. */
    const TOOL_URL = 'https://h2h.example.net/lti/1.3/register/';

    /**
     * Create a site-level LTI 1.3 tool type the way Dynamic Registration leaves one.
     *
     * @param string $launchurl The tool's launch URL.
     * @param string $customparameters As Moodle stores them: key=value lines.
     * @return int The new type's id.
     */
    private function create_registered_type(string $launchurl, string $customparameters = ''): int {
        global $CFG, $SITE;
        require_once($CFG->dirroot . '/mod/lti/locallib.php');

        $type = (object) [
            'state' => LTI_TOOL_STATE_PENDING,
            'course' => $SITE->id,
        ];
        $config = (object) [
            'lti_typename' => 'Human2Human',
            'lti_toolurl' => $launchurl,
            'lti_ltiversion' => LTI_VERSION_1P3,
            // Client IDs are unique per site, and some tests register two tools.
            'lti_clientid' => 'test-client-' . parse_url($launchurl, PHP_URL_HOST),
            'lti_coursevisible' => LTI_COURSEVISIBLE_PRECONFIGURED,
            'lti_forcessl' => 1,
            'lti_customparameters' => $customparameters,
        ];

        return lti_add_type($type, $config);
    }

    /**
     * Read a tool type straight from the table.
     *
     * @param int $typeid
     * @return \stdClass
     */
    private function get_type(int $typeid): \stdClass {
        global $DB;
        return $DB->get_record('lti_types', ['id' => $typeid], '*', MUST_EXIST);
    }

    public function test_registration_url_falls_back_to_the_hosted_service(): void {
        $this->resetAfterTest();

        $this->assertSame(lti_adapter::DEFAULT_REGISTRATION_URL, lti_adapter::registration_url());

        set_config('registrationurl', self::TOOL_URL, 'tool_human2human');
        $this->assertSame(self::TOOL_URL, lti_adapter::registration_url());
        $this->assertSame('h2h.example.net', lti_adapter::tool_domain());
    }

    public function test_set_registration_url_stores_only_an_override(): void {
        $this->resetAfterTest();

        lti_adapter::set_registration_url(self::TOOL_URL);
        $this->assertSame(self::TOOL_URL, get_config('tool_human2human', 'registrationurl'));
        $this->assertTrue(lti_adapter::is_registration_url_overridden());

        // Back to the hosted service by name: nothing stored, so a later default follows.
        lti_adapter::set_registration_url(lti_adapter::DEFAULT_REGISTRATION_URL);
        $this->assertFalse(get_config('tool_human2human', 'registrationurl'));
        $this->assertFalse(lti_adapter::is_registration_url_overridden());

        // And by leaving it empty.
        lti_adapter::set_registration_url(self::TOOL_URL);
        lti_adapter::set_registration_url('');
        $this->assertFalse(get_config('tool_human2human', 'registrationurl'));
    }

    public function test_clean_registration_url_trims_pasted_whitespace(): void {
        $this->assertSame(
            'https://h2h.example.net/lti/1.3/register/',
            lti_adapter::clean_registration_url("  https://h2h.example.net/lti/1.3/register/ \n")
        );
        $this->assertSame(
            'http://lti.localhost:5173/lti/1.3/register/',
            lti_adapter::clean_registration_url('http://lti.localhost:5173/lti/1.3/register/')
        );
    }

    /**
     * Anything Moodle's Dynamic Registration page could not open is refused.
     *
     * @dataProvider refused_registration_url_provider
     * @param string $value
     */
    public function test_clean_registration_url_refuses_what_is_not_a_web_url(string $value): void {
        $this->assertNull(lti_adapter::clean_registration_url($value));
    }

    /**
     * Values clean_registration_url() must refuse.
     *
     * @return array
     */
    public static function refused_registration_url_provider(): array {
        return [
            'script' => ['javascript:alert(1)'],
            'no scheme' => ['lti.human2human.ai/lti/1.3/register/'],
            'not a url' => ['not a url'],
        ];
    }

    public function test_find_type_matches_our_domain_and_leaves_other_tools_alone(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/lti/locallib.php');
        $this->resetAfterTest();
        set_config('registrationurl', self::TOOL_URL, 'tool_human2human');

        $this->assertNull(lti_adapter::find_type(), 'nothing registered yet');

        $other = $this->create_registered_type('https://notus.example.org/lti/launch');
        $this->assertNull(lti_adapter::find_type(), 'another vendor tool must not match');

        $ours = $this->create_registered_type('https://h2h.example.net/lti/1.3/launch/');
        $found = lti_adapter::find_type();
        $this->assertNotNull($found);
        $this->assertEquals($ours, $found->id);

        // Finishing setup must not touch the other tool.
        $this->assertTrue(lti_adapter::finish_setup());
        $untouched = $this->get_type($other);
        $this->assertEquals(LTI_TOOL_STATE_PENDING, $untouched->state);
        $this->assertEquals(LTI_COURSEVISIBLE_PRECONFIGURED, $untouched->coursevisible);
    }

    public function test_find_type_recognises_our_team_marker_on_another_host(): void {
        global $DB;
        $this->resetAfterTest();
        // Pairing started on the application host; Human2Human registered its
        // launch host. What some 1.0.0 packages left behind.
        set_config('registrationurl', 'https://app.h2h.example.net/lti/1.3/register/', 'tool_human2human');
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();

        $unmarked = $this->create_registered_type('https://lti.h2h.example.net/lti/1.3/launch/');
        $this->assertNull(lti_adapter::find_type(), 'without the marker, another host is not ours');
        $DB->set_field('lti_types', 'clientid', 'test-client-unmarked', ['id' => $unmarked]);

        $other = $this->create_registered_type('https://notus.example.org/lti/launch', "team=North\n");
        $ours = $this->create_registered_type(
            'https://lti.h2h.example.net/lti/1.3/launch/?v=2',
            "human2human_team=North High\n"
        );
        $found = lti_adapter::find_type();
        $this->assertNotNull($found);
        $this->assertEquals($ours, $found->id);
        $this->assertTrue(lti_adapter::finish_setup());

        $generator->create_module('lti', ['course' => $course->id, 'typeid' => $ours, 'name' => 'Ours']);
        $generator->create_module('lti', ['course' => $course->id, 'typeid' => $other, 'name' => 'Not ours']);
        [$total, $records] = lti_adapter::linked_activities();
        $this->assertSame(1, $total);
        $this->assertSame('Ours', $records[0]->name);

        $this->assertTrue(lti_adapter::unpair());
        $this->assertFalse($DB->record_exists('lti_types', ['id' => $ours]));
        $this->assertTrue($DB->record_exists('lti_types', ['id' => $unmarked]), 'an unmarked tool on another host stays');
        $this->assertTrue($DB->record_exists('lti_types', ['id' => $other]), 'another vendor tool must survive');
    }

    public function test_finish_setup_activates_the_tool_and_is_idempotent(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/lti/locallib.php');
        $this->resetAfterTest();
        set_config('registrationurl', self::TOOL_URL, 'tool_human2human');

        $this->assertFalse(lti_adapter::finish_setup(), 'nothing registered yet');

        $typeid = $this->create_registered_type('https://h2h.example.net/lti/1.3/launch/');
        $this->assertTrue(lti_adapter::needs_setup());

        $this->assertTrue(lti_adapter::finish_setup());

        $type = $this->get_type($typeid);
        $this->assertEquals(LTI_TOOL_STATE_CONFIGURED, $type->state);
        // Without this a teacher never sees the activity in the chooser, which is
        // the whole reason this action exists.
        $this->assertEquals(LTI_COURSEVISIBLE_ACTIVITYCHOOSER, $type->coursevisible);
        $this->assertFalse(lti_adapter::needs_setup());
        // The registration's identity must survive the update: a blank clientid
        // makes mod_lti mint a new one and every later launch fails.
        $this->assertEquals('test-client-h2h.example.net', $type->clientid);
        $this->assertEquals('h2h.example.net', $type->tooldomain);

        $config = lti_get_type_config($typeid);
        // Deep Linking lives in the type config: lti_types has no column for it.
        $this->assertEquals(1, $config['contentitem']);
        $this->assertEquals(LTI_LAUNCH_CONTAINER_EMBED, $config['launchcontainer']);
        $this->assertEquals(LTI_SETTING_ALWAYS, $config['sendname']);
        $this->assertEquals(LTI_SETTING_NEVER, $config['sendemailaddr']);
        $this->assertEquals(2, $config['ltiservice_gradesynchronization']);
        $this->assertEquals(0, $config['ltiservice_memberships']);
        // The function lti_prepare_type_for_save() rewrites forcessl with no isset() guard, so
        // a partial update would quietly clear it.
        $this->assertEquals(1, $config['forcessl']);

        // Running it again changes nothing.
        $this->assertTrue(lti_adapter::finish_setup());
        $again = $this->get_type($typeid);
        $this->assertEquals($type->state, $again->state);
        $this->assertEquals($type->coursevisible, $again->coursevisible);
        $this->assertEquals($type->clientid, $again->clientid);
        $this->assertEquals($config, lti_get_type_config($typeid));
    }

    public function test_unpair_removes_every_registration_of_our_tool_and_nothing_else(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('registrationurl', self::TOOL_URL, 'tool_human2human');

        $this->assertFalse(lti_adapter::unpair(), 'nothing registered yet');

        $other = $this->create_registered_type('https://notus.example.org/lti/launch');
        // Pairing twice without unpairing leaves two types; unpairing removes both.
        $this->create_registered_type('https://h2h.example.net/lti/1.3/launch/');
        $DB->set_field('lti_types', 'clientid', 'first-pairing', ['tooldomain' => 'h2h.example.net']);
        $this->create_registered_type('https://h2h.example.net/lti/1.3/launch/');

        $this->assertTrue(lti_adapter::unpair());

        $this->assertNull(lti_adapter::find_type());
        $this->assertFalse($DB->record_exists('lti_types', ['tooldomain' => 'h2h.example.net']));
        $this->assertTrue($DB->record_exists('lti_types', ['id' => $other]), 'another vendor tool must survive');
    }

    public function test_team_name_comes_from_the_registration_custom_parameter(): void {
        $this->resetAfterTest();
        set_config('registrationurl', self::TOOL_URL, 'tool_human2human');

        $typeid = $this->create_registered_type(
            'https://h2h.example.net/lti/1.3/launch/',
            "other=1\nhuman2human_team=North High = School\n"
        );
        $this->assertSame('North High = School', lti_adapter::team_name($this->get_type($typeid)));
    }

    public function test_team_name_is_null_for_a_tool_registered_without_one(): void {
        $this->resetAfterTest();
        set_config('registrationurl', self::TOOL_URL, 'tool_human2human');

        $typeid = $this->create_registered_type('https://h2h.example.net/lti/1.3/launch/');
        $this->assertNull(lti_adapter::team_name($this->get_type($typeid)));
    }

    public function test_linked_activities_lists_every_registration_of_our_tool_and_nothing_else(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('registrationurl', self::TOOL_URL, 'tool_human2human');
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['fullname' => 'Civics 101']);

        $this->assertSame([0, []], lti_adapter::linked_activities());

        $earlier = $this->create_registered_type('https://h2h.example.net/lti/1.3/launch/');
        // Client IDs are unique per site, and the next type has the same host.
        $DB->set_field('lti_types', 'clientid', 'test-client-earlier', ['id' => $earlier]);
        // A reconnect registers a new type; activities made under the old one still count.
        $ours = $this->create_registered_type('https://h2h.example.net/lti/1.3/launch/?v=2');
        $other = $this->create_registered_type('https://notus.example.org/lti/launch');
        $generator->create_module('lti', ['course' => $course->id, 'typeid' => $earlier, 'name' => 'Debate practice']);
        $generator->create_module('lti', ['course' => $course->id, 'typeid' => $ours, 'name' => 'Interview practice']);
        $generator->create_module('lti', ['course' => $course->id, 'typeid' => $other, 'name' => 'Not ours']);

        [$total, $records] = lti_adapter::linked_activities();
        $this->assertSame(2, $total);
        $names = array_column($records, 'name');
        sort($names);
        $this->assertSame(['Debate practice', 'Interview practice'], $names);
        $this->assertSame('Civics 101', $records[0]->coursename);

        // Paged: the total stays, the page shrinks.
        [$total, $records] = lti_adapter::linked_activities(0, 1);
        $this->assertSame(2, $total);
        $this->assertCount(1, $records);
    }
}
