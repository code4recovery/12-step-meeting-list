<?php

/**
 * Tests for the group's external id and the program in the meetings feed.
 * In the feed group_id is the external id, and group_post_id is the WordPress post id.
 */
class GroupIdTest extends WP_UnitTestCase
{
    const ADDRESS = '82 Firmount Road, Goede Hoop, Cape Town, 7130, South Africa';

    public function set_up()
    {
        global $tsml_program;
        parent::set_up();
        $tsml_program = 'aa';

        // geocode from the overrides list so no network request is made
        tsml_custom_addresses([
            self::ADDRESS => [
                'formatted_address' => self::ADDRESS,
                'city' => 'Cape Town',
                'latitude' => -34.065333,
                'longitude' => 18.836000,
                'approximate' => 'no',
            ],
        ]);
    }

    public function tear_down()
    {
        global $tsml_program, $tsml_cache_writable;
        $tsml_program = 'aa';
        $tsml_cache_writable = false;
        $_POST = [];
        parent::tear_down();
    }

    private function import($group_id, $group = 'Monday Group')
    {
        tsml_import_buffer_set(tsml_import_sanitize_meetings([[
            'name' => 'Monday Meeting',
            'day' => 'Monday',
            'time' => '7:00 PM',
            'location' => 'Community Hall',
            'address' => self::ADDRESS,
            'group' => $group,
            'group_id' => $group_id,
        ]]));
        tsml_import_buffer_next(25);
        return tsml_get_meetings([], false)[0];
    }

    private function save($meeting_id, $fields)
    {
        global $tsml_nonce;
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $_POST = array_merge([
            'tsml_nonce' => wp_create_nonce($tsml_nonce),
            'post_type' => 'tsml_meeting',
            'post_status' => 'publish',
            'day' => '1',
            'time' => '19:00',
            'end_time' => '',
            'in_person' => 'yes',
            'location' => 'Community Hall',
            'location_notes' => '',
            'formatted_address' => self::ADDRESS,
            'latitude' => '-34.065333',
            'longitude' => '18.836000',
            'timezone' => '',
            'conference_url_notes' => '',
            'conference_phone' => '',
            'conference_phone_notes' => '',
            'region' => tsml_get_meeting($meeting_id)->region_id,
            'group_status' => 'group',
            'group' => 'Monday Group',
            'group_notes' => '',
        ], $fields);
        // the save handler compares against values a new meeting doesn't have yet
        @wp_update_post(['ID' => $meeting_id, 'post_title' => 'Monday Meeting']);
        return tsml_get_meetings([], false)[0];
    }

    public function test_sanitize_group_id()
    {
        global $tsml_program;
        $this->assertSame('000123456', tsml_sanitize_group_id('000123456'));
        $this->assertSame('000123456', tsml_sanitize_group_id(' 123456 '));
        $this->assertSame('', tsml_sanitize_group_id('1234567890'));
        $this->assertSame('', tsml_sanitize_group_id('G-123'));
        $this->assertSame('', tsml_sanitize_group_id(''));

        $tsml_program = 'na';
        $this->assertSame('G-123', tsml_sanitize_group_id('G-123'));
        $this->assertSame('42', tsml_sanitize_group_id('42'));
    }

    public function test_feed_has_program_and_string_group_id()
    {
        $meeting = $this->import('000123456');
        $this->assertSame('aa', $meeting['program']);
        $this->assertSame('000123456', $meeting['group_id']);
        $this->assertSame('tsml_group', get_post_type($meeting['group_post_id']));

        // the link between the meeting and group is unaffected
        $this->assertEquals($meeting['group_post_id'], get_post_meta($meeting['id'], 'group_id', true));
        $this->assertEquals($meeting['group_post_id'], tsml_get_meeting($meeting['id'])->group_id);
        $this->assertSame('000123456', tsml_get_meeting($meeting['id'])->external_group_id);

        // both can be filtered on
        $this->assertCount(1, tsml_get_meetings(['group_id' => '000123456'], false));
        $this->assertCount(0, tsml_get_meetings(['group_id' => '000123457'], false));
        $this->assertCount(1, tsml_get_meetings(['group_post_id' => $meeting['group_post_id']], false));
    }

    public function test_group_id_left_out_when_not_set()
    {
        $meeting = $this->import('');
        $this->assertArrayNotHasKey('group_id', $meeting);
        $this->assertArrayHasKey('group_post_id', $meeting);
    }

    public function test_import_ignores_integer_group_id_from_older_feeds()
    {
        $this->assertArrayNotHasKey('group_id', $this->import(1234));
    }

    public function test_group_id_needs_a_group()
    {
        $this->assertArrayNotHasKey('group_id', $this->import('000123456', ''));
    }

    public function test_group_id_change_is_detected()
    {
        $old = ['group' => 'Monday Group', 'group_id' => '000123456'];
        $new = ['group' => 'Monday Group', 'group_id' => '000123457'];
        $this->assertSame(['group_id'], tsml_compare_meetings($old, $new));
        $this->assertNull(tsml_compare_meetings(['group_id' => '1'], ['group_id' => '2']));
    }

    public function test_edit_screen_saves_group_id()
    {
        $id = $this->import('')['id'];

        $this->assertSame('000123456', $this->save($id, ['external_group_id' => '000123456'])['group_id']);

        // not valid, so the old one is kept
        $this->assertSame('000123456', $this->save($id, ['external_group_id' => 'nope'])['group_id']);

        $this->assertArrayNotHasKey('group_id', $this->save($id, ['external_group_id' => '']));
    }

    public function test_change_email_shows_external_id()
    {
        $id = $this->import('000123456')['id'];
        $old = tsml_get_meeting($id);
        $new = tsml_get_meeting($id);
        $old->name = $new->name = 'Monday Meeting';
        $new->external_group_id = '000123457';

        reset_phpmailer_instance();
        tsml_email_meeting_change(['someone@example.org'], $new, $old);
        $this->assertStringContainsString('000123457', tests_retrieve_phpmailer_instance()->get_sent()->body);
        $this->assertNotSame('000123457', $new->group_id);
    }

    public function test_outdated_cache_is_ignored()
    {
        global $tsml_cache, $tsml_cache_writable, $tsml_program;
        $id = $this->import('000123456')['id'];
        $tsml_cache_writable = true;

        // as written by an older version
        file_put_contents(WP_CONTENT_DIR . $tsml_cache, json_encode([['id' => $id, 'group_id' => 12]]));
        $this->assertSame('000123456', tsml_get_meetings()[0]['group_id']);

        // program changed
        $tsml_program = 'na';
        $this->assertSame('na', tsml_get_meetings()[0]['program']);
    }
}
