<?php

/**
 * Tests how meeting metadata is read, who can write it, and which meetings accept feedback.
 */
class MeetingMetaTest extends WP_Ajax_UnitTestCase
{
    const ADDRESS = '82 Firmount Road, Goede Hoop, Cape Town, 7130, South Africa';

    private $location_id;
    private $group_id;
    private $meeting_id;

    public function set_up()
    {
        global $tsml_feedback_addresses;

        parent::set_up();

        // geocode from the overrides list so no network request is made
        tsml_custom_addresses([
            self::ADDRESS => [
                'formatted_address' => self::ADDRESS,
                'city' => 'Cape Town',
                'latitude' => -34.065333,
                'longitude' => 18.836,
                'approximate' => 'no',
            ],
        ]);

        $tsml_feedback_addresses = ['webservant@example.org'];

        $this->location_id = self::factory()->post->create(['post_type' => 'tsml_location', 'post_title' => 'Church Hall']);
        update_post_meta($this->location_id, 'formatted_address', self::ADDRESS);

        $this->group_id = self::factory()->post->create(['post_type' => 'tsml_group', 'post_title' => 'Friday Group']);
        update_post_meta($this->group_id, 'email', 'friday@example.org');

        $this->meeting_id = $this->create_meeting('publish');
        update_post_meta($this->meeting_id, 'group_id', $this->group_id);

        reset_phpmailer_instance();
    }

    public function tear_down()
    {
        global $tsml_feedback_addresses;
        $tsml_feedback_addresses = [];
        $_POST = [];
        parent::tear_down();
    }

    private function create_meeting($status, $author = 0)
    {
        $meeting_id = self::factory()->post->create([
            'post_type' => 'tsml_meeting',
            'post_title' => 'Friday Night',
            'post_status' => $status,
            'post_author' => $author,
            'post_parent' => $this->location_id,
        ]);
        update_post_meta($meeting_id, 'day', '5');
        update_post_meta($meeting_id, 'time', '20:00');
        update_post_meta($meeting_id, 'types', ['O']);
        return $meeting_id;
    }

    /**
     * store a raw value, as an older version of the plugin could have
     */
    private function set_raw_group_id($meeting_id, $value)
    {
        global $wpdb;
        delete_post_meta($meeting_id, 'group_id');
        $wpdb->insert($wpdb->postmeta, ['post_id' => $meeting_id, 'meta_key' => 'group_id', 'meta_value' => $value]);
        wp_cache_delete($meeting_id, 'post_meta');
    }

    private function send_feedback($fields = [])
    {
        global $tsml_nonce;
        $_POST = array_merge([
            'tsml_nonce' => wp_create_nonce($tsml_nonce),
            'meeting_id' => $this->meeting_id,
            'tsml_name' => 'Pat',
            'tsml_email' => 'pat@example.org',
            'tsml_message' => 'The time has changed.',
        ], $fields);
        $this->_last_response = '';
        try {
            $this->_handleAjax('tsml_feedback');
        } catch (WPAjaxDieContinueException $e) {
            return $this->_last_response;
        } catch (WPAjaxDieStopException $e) {
            return $this->_last_response . $e->getMessage();
        }
        return $this->_last_response;
    }

    public function test_get_meta_returns_fields_for_one_post_or_all()
    {
        $this->assertSame('friday@example.org', tsml_get_meta('tsml_group', $this->group_id)['email']);
        $this->assertSame('friday@example.org', tsml_get_meta('tsml_group', (string) $this->group_id)['email']);
        $this->assertSame('friday@example.org', tsml_get_meta('tsml_group')[$this->group_id]['email']);
        $this->assertSame(['O'], tsml_get_meta('tsml_meeting')[$this->meeting_id]['types']);
        $this->assertSame(self::ADDRESS, tsml_get_meta('tsml_location')[$this->location_id]['formatted_address']);
        $this->assertArrayNotHasKey($this->location_id, tsml_get_meta('tsml_group'));
    }

    public function test_get_meta_only_uses_a_numeric_id()
    {
        $queries = [];
        add_filter('query', function ($query) use (&$queries) {
            $queries[] = $query;
            return $query;
        });

        $this->assertSame([], tsml_get_meta('tsml_group', 'abc'));
        $this->assertCount(0, $queries);

        $this->assertSame('friday@example.org', tsml_get_meta('tsml_group', $this->group_id . ' OR 1=1')['email']);
        $this->assertNotEmpty($queries);
        $this->assertStringNotContainsString('OR 1=1', implode(' ', $queries));
    }

    public function test_get_meeting_includes_its_group()
    {
        $meeting = tsml_get_meeting($this->meeting_id);
        $this->assertEquals($this->group_id, $meeting->group_id);
        $this->assertSame('Friday Group', $meeting->group);
        $this->assertSame('friday@example.org', $meeting->email);
    }

    public function test_get_meeting_ignores_a_group_id_that_is_not_a_group()
    {
        foreach (['abc', '0 OR 1=1', '999999', (string) $this->location_id] as $value) {
            $this->set_raw_group_id($this->meeting_id, $value);
            $meeting = tsml_get_meeting($this->meeting_id);
            $this->assertNull($meeting->group_id, $value);
            $this->assertNull($meeting->group, $value);
        }
    }

    public function test_feedback_is_sent_for_a_published_meeting()
    {
        $this->assertStringContainsString('Thank you', $this->send_feedback());
        $this->assertStringContainsString('Friday Night', tests_retrieve_phpmailer_instance()->get_sent()->subject);
    }

    public function test_feedback_checks_the_nonce_before_loading_the_meeting()
    {
        $loaded = false;
        add_filter('get_post_metadata', function ($value) use (&$loaded) {
            $loaded = true;
            return $value;
        });
        $this->assertStringContainsString('nonce', $this->send_feedback(['tsml_nonce' => 'wrong']));
        $this->assertFalse($loaded);
        $this->assertFalse(tests_retrieve_phpmailer_instance()->get_sent());
    }

    public function test_feedback_is_refused_for_anything_but_a_published_meeting()
    {
        $ids = [$this->create_meeting('draft'), $this->create_meeting('private'), $this->group_id, self::factory()->post->create(), 999999, 0];
        foreach ($ids as $id) {
            $this->assertStringContainsString('Email was not sent', $this->send_feedback(['meeting_id' => $id]));
        }
        $this->assertFalse(tests_retrieve_phpmailer_instance()->get_sent());
    }

    public function test_plugin_fields_cannot_be_set_as_custom_fields()
    {
        foreach (['contributor', 'administrator'] as $role) {
            $this->_setRole($role);
            $meeting_id = $this->create_meeting('draft', get_current_user_id());

            // the inputs WordPress reads when any post is saved
            foreach (['group_id', 'external_group_id', 'feedback_emails', 'email'] as $key) {
                $_POST = ['metakeyinput' => $key, 'metavalue' => '123'];
                $this->assertFalse(add_meta($meeting_id), "$role $key");
                $this->assertSame('', get_post_meta($meeting_id, $key, true), "$role $key");
            }
        }
    }

    public function test_plugin_fields_are_restricted_on_locations_and_groups()
    {
        $this->_setRole('administrator');
        foreach ([$this->location_id, $this->group_id, $this->meeting_id] as $post_id) {
            foreach (['add_post_meta', 'edit_post_meta', 'delete_post_meta'] as $capability) {
                $this->assertFalse(current_user_can($capability, $post_id, 'group_id'));
            }
        }
    }

    public function test_other_custom_fields_still_work()
    {
        $this->_setRole('contributor');
        $meeting_id = $this->create_meeting('draft', get_current_user_id());
        $_POST = ['metakeyinput' => 'theme_field', 'metavalue' => 'abc'];
        $this->assertNotFalse(add_meta($meeting_id));
        $this->assertSame('abc', get_post_meta($meeting_id, 'theme_field', true));

        // the same names on other post types belong to someone else
        $post_id = self::factory()->post->create(['post_status' => 'draft', 'post_author' => get_current_user_id()]);
        $this->assertTrue(current_user_can('add_post_meta', $post_id, 'group_id'));
    }

    public function test_edit_form_still_saves_plugin_fields()
    {
        global $tsml_nonce;
        $this->_setRole('editor');
        $meeting_id = $this->create_meeting('publish', get_current_user_id());
        $_POST = [
            'tsml_nonce' => wp_create_nonce($tsml_nonce),
            'post_type' => 'tsml_meeting',
            'post_title' => 'Friday Night',
            'post_status' => 'publish',
            'day' => '6',
            'time' => '20:00',
            'end_time' => '',
            'types' => ['C'],
            'in_person' => 'yes',
            'conference_url' => '',
            'conference_url_notes' => '',
            'conference_phone' => '',
            'conference_phone_notes' => '',
            'location' => 'Church Hall',
            'formatted_address' => self::ADDRESS,
            'latitude' => '-34.065333',
            'longitude' => '18.836',
            'location_notes' => '',
            'timezone' => '',
            'group_status' => 'group',
            'group' => 'Friday Group',
            'group_notes' => '',
            'email' => 'new@example.org',
        ];
        wp_update_post(['ID' => $meeting_id, 'post_title' => 'Friday Night', 'post_status' => 'publish']);

        $this->assertEquals($this->group_id, get_post_meta($meeting_id, 'group_id', true));
        $this->assertSame('6', get_post_meta($meeting_id, 'day', true));
        $this->assertSame(['C'], get_post_meta($meeting_id, 'types', true));
        $this->assertSame('new@example.org', get_post_meta($this->group_id, 'email', true));
    }
}
