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
require_once($CFG->dirroot . '/admin/tool/log/store/xapi/src/autoload.php');
require_once($CFG->dirroot . '/admin/tool/log/store/xapi/src/transformer/repos/TestRepository.php');

/**
 * Unit tests for personal-data redaction in free text.
 *
 * @package   logstore_xapi
 * @copyright 2026 Flavio <flavio@ferreira-michell.org>
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversDefaultClass \src\transformer\utils\redact_free_text
 */
final class redact_free_text_test extends \basic_testcase {
    /**
     * Redact text with a test repository.
     *
     * @param string|null $text The input text.
     * @param int $courseid The course id.
     * @param array $userids The user ids whose names must be redacted.
     * @param array $users The test users.
     * @param array $settings Transformer settings; the site-wide name lookup is on unless they say otherwise.
     * @param bool $html Whether the text is HTML, for when redaction is off.
     * @return string
     */
    private function redact(
        ?string $text,
        int $courseid = 0,
        array $userids = [],
        array $users = [],
        array $settings = [],
        bool $html = false
    ): string {
        $data = (object) ['user' => $users];
        $config = [
            'repo' => new \src\transformer\repos\TestRepository($data),
            'redact_free_text' => true,
            'redact_site_names' => true,
            ...$settings,
        ];
        return \src\transformer\utils\redact_free_text($config, $text, $courseid, $userids, $html);
    }

    /**
     * Personal identifiers and the author's names are replaced.
     *
     * @covers ::redact_free_text
     * @return void
     */
    public function test_redacts_personal_identifiers_and_author_name(): void {
        $users = [(object) [
            'id' => 2,
            'firstname' => 'sakura',
            'lastname' => 'uchiha',
            'username' => 'learner2',
        ]];

        $text = '<p>Sakura Uchiha a.b@example.com https://example.org/path 07700 900123 '
            . 'AB 12 34 56 C SW1A 1AA 123456</p>';

        $this->assertSame(
            '[name] [name] [email] [url] [phone] [ni] [postcode] [number]',
            $this->redact($text, 0, [2], $users, ['redact_regions' => ['gb']])
        );
        // The setting is saved as a comma-separated list.
        $this->assertSame(
            '[name] [name] [email] [url] [phone] [ni] [postcode] [number]',
            $this->redact($text, 0, [2], $users, ['redact_regions' => 'gb'])
        );
    }

    /**
     * Without a region, only the identifiers written the same everywhere are replaced.
     *
     * @covers ::redact_free_text
     * @covers ::redact_free_text_patterns
     * @return void
     */
    public function test_regional_identifiers_are_kept_unless_the_region_is_chosen(): void {
        $text = 'a.b@example.com https://example.org/path 07700 900123 AB 12 34 56 C SW1A 1AA 1234567';

        $this->assertSame(
            '[email] [url] 07700 [number] AB 12 34 56 C SW1A 1AA [number]',
            $this->redact($text)
        );
    }

    /**
     * Every region a site can choose has the language string its setting shows.
     *
     * @covers ::redact_free_text_regions
     * @return void
     */
    public function test_every_region_has_a_label(): void {
        foreach (array_keys(\src\transformer\utils\redact_free_text_regions()) as $region) {
            $this->assertTrue(get_string_manager()->string_exists('redact_regions_' . $region, 'logstore_xapi'));
        }
    }

    /**
     * A marker is never taken for a name, and a region's markers are plain words in brackets.
     *
     * @covers ::redact_free_text
     * @covers ::redact_free_text_markers
     * @return void
     */
    public function test_markers_are_kept_and_never_redacted_as_names(): void {
        $markers = \src\transformer\utils\redact_free_text_markers();
        foreach (['name', 'email', 'url', 'number', 'ni', 'postcode', 'phone'] as $marker) {
            $this->assertContains($marker, $markers);
        }
        foreach ($markers as $marker) {
            $this->assertMatchesRegularExpression('/^[a-z]+$/', $marker);
        }

        // A user called "Phone" does not turn the marker for a phone number into a name.
        $users = [(object) ['id' => 2, 'firstname' => 'Phone', 'lastname' => 'Email', 'username' => 'learner2']];
        $this->assertSame(
            '[phone] [email]',
            $this->redact('07700 900123 a.b@example.com', 0, [2], $users, ['redact_regions' => ['gb']])
        );
    }

    /**
     * The site-wide lookup is a choice: without it, only the people passed in are named.
     *
     * @covers ::redact_free_text
     * @return void
     */
    public function test_site_wide_name_lookup_is_off_unless_chosen(): void {
        $users = [
            (object) ['id' => 2, 'firstname' => 'Sakura', 'lastname' => '', 'username' => 'learner2'],
            (object) ['id' => 3, 'firstname' => 'Kensuke', 'lastname' => '', 'username' => 'learner3'],
        ];

        $this->assertSame(
            '[name] asked Kensuke.',
            $this->redact('Sakura asked Kensuke.', 0, [2], $users, ['redact_site_names' => false])
        );
        $this->assertSame('[name] asked [name].', $this->redact('Sakura asked Kensuke.', 0, [2], $users));
    }

    /**
     * A site's own words are left alone by the site-wide lookup.
     *
     * @covers ::redact_free_text
     * @return void
     */
    public function test_site_ignore_words_are_not_redacted(): void {
        $users = [(object) ['id' => 2, 'firstname' => 'Scenario', 'lastname' => 'Synthetic', 'username' => 'svc']];

        $this->assertSame('[name] one is [name].', $this->redact('Scenario one is synthetic.', 0, [], $users));
        $this->assertSame(
            'Scenario one is synthetic.',
            $this->redact('Scenario one is synthetic.', 0, [], $users, ['redact_ignore_words' => "scenario,\nSynthetic"])
        );
    }

    /**
     * Names of course enrollees are removed while common words stay readable.
     *
     * @covers ::redact_free_text
     * @return void
     */
    public function test_redacts_course_enrollee_name_but_keeps_common_word(): void {
        $users = [(object) [
            'id' => 3,
            'firstname' => 'kensuke',
            'lastname' => 'aida',
            'username' => 'learner3',
        ]];
        $data = (object) [
            'user' => $users,
            'enrol' => [(object) ['id' => 10, 'courseid' => 2]],
            'user_enrolments' => [(object) ['id' => 20, 'enrolid' => 10, 'userid' => 3]],
        ];
        $config = ['repo' => new \src\transformer\repos\TestRepository($data), 'redact_site_names' => true];

        $this->assertSame(
            '[name] May passed.',
            \src\transformer\utils\redact_free_text($config, 'Kensuke May passed.', 2)
        );
    }

    /**
     * Names that are common words are not removed by the site-wide name lookup.
     *
     * @covers ::redact_free_text
     * @return void
     */
    public function test_does_not_redact_common_words_from_other_accounts(): void {
        $users = [
            (object) ['id' => 2, 'firstname' => 'may', 'lastname' => '', 'username' => 'mayuser'],
            (object) ['id' => 3, 'firstname' => 'will', 'lastname' => '', 'username' => 'willuser'],
            (object) ['id' => 4, 'firstname' => 'mark', 'lastname' => '', 'username' => 'markuser'],
        ];

        $this->assertSame('May will mark.', $this->redact('May will mark.', 0, [], $users));
    }

    /**
     * The site-wide name lookup matches stored names regardless of case.
     *
     * @covers ::redact_free_text
     * @return void
     */
    public function test_global_name_lookup_is_case_insensitive(): void {
        $users = [(object) ['id' => 2, 'firstname' => 'Sakura', 'lastname' => '', 'username' => 'sakura']];

        $this->assertSame('[name] replied.', $this->redact('sakura replied.', 0, [], $users));
    }

    /**
     * Empty input is safe and normalized text is capped after HTML decoding.
     *
     * @covers ::redact_free_text
     * @return void
     */
    public function test_empty_html_and_length_boundaries(): void {
        $this->assertSame('', $this->redact(null));
        $this->assertSame('', $this->redact(''));
        $this->assertSame('one & two', $this->redact('<p>one &amp; two</p>'));
        $this->assertSame(1000, mb_strlen($this->redact(str_repeat('x', 1200))));
    }

    /**
     * With redaction off the text is what was sent before redaction existed: as written, or with its HTML removed.
     *
     * @covers ::redact_free_text
     * @return void
     */
    public function test_disabled_redaction_sends_the_text_as_before(): void {
        $users = [(object) ['id' => 2, 'firstname' => 'sakura', 'lastname' => 'uchiha']];
        $text = '<p>Sakura  Uchiha at a.b@example.org</p>' . str_repeat('x', 1200);
        $off = ['redact_free_text' => false];

        $this->assertSame($text, $this->redact($text, 0, [2], $users, $off));
        $this->assertSame(
            \src\transformer\utils\get_string_html_removed($text),
            $this->redact($text, 0, [2], $users, $off, true)
        );
    }
}
