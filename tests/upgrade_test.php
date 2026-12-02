<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace logstore_xapi;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/admin/tool/log/store/xapi/lib.php');
require_once($CFG->dirroot . '/admin/tool/log/store/xapi/src/autoload.php');
require_once($CFG->dirroot . '/admin/tool/log/store/xapi/db/upgrade.php');

/**
 * Tests for plugin upgrade behavior.
 *
 * @package   logstore_xapi
 * @copyright 2026 Flavio <flavio@ferreira-michell.org>
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    ::logstore_xapi_upgrade_content_settings
 */
final class upgrade_test extends \advanced_testcase {
    /**
     * Unset text gates preserve the previous Send content behavior on upgrade.
     *
     * @covers ::logstore_xapi_upgrade_content_settings
     * @return void
     */
    public function test_upgrade_enables_unset_text_settings(): void {
        $this->resetAfterTest();
        unset_config('sendcontent', 'logstore_xapi');
        unset_config('sendessaytext', 'logstore_xapi');
        unset_config('sendgradingfeedback', 'logstore_xapi');

        logstore_xapi_upgrade_content_settings();

        $this->assertTrue((bool) get_config('logstore_xapi', 'sendessaytext'));
        $this->assertTrue((bool) get_config('logstore_xapi', 'sendgradingfeedback'));
    }

    /**
     * An old Send content opt-out remains an opt-out for the new text settings.
     *
     * @covers ::logstore_xapi_upgrade_content_settings
     * @return void
     */
    public function test_upgrade_inherits_send_content_opt_out(): void {
        $this->resetAfterTest();
        set_config('sendcontent', 0, 'logstore_xapi');
        unset_config('sendessaytext', 'logstore_xapi');
        unset_config('sendgradingfeedback', 'logstore_xapi');

        logstore_xapi_upgrade_content_settings();

        $this->assertFalse((bool) get_config('logstore_xapi', 'sendessaytext'));
        $this->assertFalse((bool) get_config('logstore_xapi', 'sendgradingfeedback'));
    }

    /**
     * Explicit admin choices remain unchanged by the compatibility migration.
     *
     * @covers ::logstore_xapi_upgrade_content_settings
     * @return void
     */
    public function test_upgrade_preserves_saved_text_settings(): void {
        $this->resetAfterTest();
        set_config('sendessaytext', 0, 'logstore_xapi');
        set_config('sendgradingfeedback', 0, 'logstore_xapi');

        logstore_xapi_upgrade_content_settings();

        $this->assertFalse((bool) get_config('logstore_xapi', 'sendessaytext'));
        $this->assertFalse((bool) get_config('logstore_xapi', 'sendgradingfeedback'));
    }

    /**
     * A site that sent text as written keeps doing so: redaction starts off on upgrade.
     *
     * @covers ::logstore_xapi_upgrade_content_settings
     * @return void
     */
    public function test_upgrade_leaves_redaction_off_unless_saved(): void {
        $this->resetAfterTest();
        unset_config('redactfreetext', 'logstore_xapi');

        logstore_xapi_upgrade_content_settings();
        $this->assertSame('0', get_config('logstore_xapi', 'redactfreetext'));

        set_config('redactfreetext', 1, 'logstore_xapi');
        logstore_xapi_upgrade_content_settings();
        $this->assertSame('1', get_config('logstore_xapi', 'redactfreetext'));
    }

    /**
     * The upgrade leaves the saved routes alone: a new event is off until it is chosen.
     *
     * @covers ::logstore_xapi_upgrade_content_settings
     * @return void
     */
    public function test_upgrade_does_not_change_saved_routes(): void {
        $this->resetAfterTest();
        set_config('routes', '\\core\\event\\course_viewed', 'logstore_xapi');

        logstore_xapi_upgrade_content_settings();

        $this->assertSame('\\core\\event\\course_viewed', get_config('logstore_xapi', 'routes'));
    }
}
