<?php

/**
 * Tests that users who can only edit their own posts (Contributors, Authors) can't change or read
 * other people's data: exports, bulk actions, and the locations and groups that meetings share.
 */
class PermissionsTest extends WP_Ajax_UnitTestCase
{
    const ADDRESS = '82 Firmount Road, Goede Hoop, Cape Town, 7130, South Africa';
    const OTHER_ADDRESS = '1 Other Road, Cape Town, 7130, South Africa';

    private $location_id;
    private $group_id;
    private $meeting_id;

    public function set_up()
    {
        parent::set_up();

        // geocode from the overrides list so no network request is made
        $geocode = ['city' => 'Cape Town', 'latitude' => -34.065333, 'longitude' => 18.836, 'approximate' => 'no'];
        tsml_custom_addresses([
            self::ADDRESS => $geocode + ['formatted_address' => self::ADDRESS],
            self::OTHER_ADDRESS => $geocode + ['formatted_address' => self::OTHER_ADDRESS],
        ]);

        // a published meeting, location and group that belong to an editor
        $editor_id = self::factory()->user->create(['role' => 'editor']);
        $this->location_id = self::factory()->post->create([
            'post_type' => 'tsml_location',
            'post_title' => 'Church Hall',
            'post_author' => $editor_id,
        ]);
        update_post_meta($this->location_id, 'formatted_address', self::ADDRESS);
        update_post_meta($this->location_id, 'latitude', '-34.065333');
        update_post_meta($this->location_id, 'longitude', '18.836');
        $this->group_id = self::factory()->post->create([
            'post_type' => 'tsml_group',
            'post_title' => 'Friday Group',
            'post_author' => $editor_id,
        ]);
        update_post_meta($this->group_id, 'paypal', 'RealGroup');
        update_post_meta($this->group_id, 'contact_1_name', 'Jane Private');
        update_post_meta($this->group_id, 'contact_1_email', 'jane@example.org');
        $this->meeting_id = $this->create_meeting($editor_id, 'publish', $this->location_id, $this->group_id);
    }

    public function tear_down()
    {
        $_POST = $_GET = [];
        parent::tear_down();
    }

    private function create_meeting($author, $status, $location_id = 0, $group_id = 0)
    {
        $meeting_id = self::factory()->post->create([
            'post_type' => 'tsml_meeting',
            'post_title' => 'Friday Night',
            'post_status' => $status,
            'post_author' => $author,
            'post_parent' => $location_id,
        ]);
        update_post_meta($meeting_id, 'day', '5');
        update_post_meta($meeting_id, 'time', '20:00');
        update_post_meta($meeting_id, 'types', ['O']);
        if ($group_id) {
            update_post_meta($meeting_id, 'group_id', $group_id);
        }
        return $meeting_id;
    }

    private function log_in($role)
    {
        $this->_setRole($role);
        return get_current_user_id();
    }

    /**
     * save a meeting the way the edit screen does
     */
    private function save_meeting($meeting_id, $fields = [])
    {
        global $tsml_nonce;
        $_POST = wp_slash(array_merge([
            'tsml_nonce' => wp_create_nonce($tsml_nonce),
            'post_type' => 'tsml_meeting',
            'post_title' => 'Friday Night',
            'post_status' => get_post_status($meeting_id),
            'day' => '5',
            'time' => '20:00',
            'end_time' => '',
            'types' => ['O'],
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
        ], $fields));
        wp_update_post(['ID' => $meeting_id, 'post_title' => $_POST['post_title'], 'post_status' => $_POST['post_status']]);
    }

    private function ajax($action)
    {
        global $tsml_nonce;
        $_GET['nonce'] = wp_create_nonce($tsml_nonce);
        $this->_last_response = '';
        try {
            $this->_handleAjax($action);
        } catch (WPAjaxDieContinueException $e) {
            return $this->_last_response . $e->getMessage();
        } catch (WPAjaxDieStopException $e) {
            return $this->_last_response . $e->getMessage();
        }
        return $this->_last_response;
    }

    public function limited_roles()
    {
        return [['contributor'], ['author']];
    }

    /**
     * @dataProvider limited_roles
     */
    public function test_exports_are_refused($role)
    {
        $this->log_in($role);
        $this->assertStringContainsString('sufficient permissions', $this->ajax('csv'));
        $this->assertStringContainsString('sufficient permissions', $this->ajax('contacts'));
    }

    public function test_csv_export_needs_a_nonce()
    {
        $this->log_in('editor');
        $_GET = [];
        $this->expectException(WPAjaxDieStopException::class);
        $this->expectExceptionMessage('Security check failed');
        $this->_handleAjax('csv');
    }

    /**
     * @dataProvider limited_roles
     */
    public function test_group_typeahead_omits_private_contacts($role)
    {
        $this->log_in($role);
        $response = $this->ajax('tsml_groups');
        $this->assertStringContainsString('RealGroup', $response);
        $this->assertStringNotContainsString('Jane Private', $response);
        $this->assertStringNotContainsString('jane@example.org', $response);
    }

    public function test_group_typeahead_includes_contacts_for_editors_and_own_groups()
    {
        $this->log_in('editor');
        $this->assertStringContainsString('Jane Private', $this->ajax('tsml_groups'));

        $group_id = self::factory()->post->create(['post_type' => 'tsml_group', 'post_title' => 'My Group']);
        update_post_meta($group_id, 'contact_1_name', 'My Contact');
        $this->create_meeting($this->log_in('contributor'), 'draft', 0, $group_id);
        $response = $this->ajax('tsml_groups');
        $this->assertStringContainsString('My Contact', $response);
        $this->assertStringNotContainsString('Jane Private', $response);
    }

    public function test_geocode_cache_is_only_for_administrators()
    {
        $this->log_in('editor');
        $this->assertStringContainsString('sufficient permissions', $this->ajax('tsml_geocodes'));
    }

    /**
     * @dataProvider limited_roles
     */
    public function test_bulk_actions_skip_other_peoples_meetings($role)
    {
        $own_id = $this->create_meeting($this->log_in($role), 'draft', $this->location_id);
        apply_filters('handle_bulk_actions-edit-tsml_meeting', '', 'tsml_add_tc', [$this->meeting_id, $own_id]);
        $this->assertNotContains('TC', get_post_meta($this->meeting_id, 'types', true));
        $this->assertContains('TC', get_post_meta($own_id, 'types', true));
    }

    public function test_bulk_actions_work_for_editors()
    {
        $this->log_in('editor');
        apply_filters('handle_bulk_actions-edit-tsml_meeting', '', 'tsml_add_tc', [$this->meeting_id]);
        $this->assertContains('TC', get_post_meta($this->meeting_id, 'types', true));
    }

    /**
     * @dataProvider limited_roles
     */
    public function test_shared_location_and_group_are_linked_but_not_changed($role)
    {
        $own_id = $this->create_meeting($this->log_in($role), 'draft');
        $this->save_meeting($own_id, [
            'location' => 'Changed Hall',
            'location_notes' => 'Changed notes',
            'timezone' => 'Africa/Johannesburg',
            'group_notes' => 'Changed notes',
            'paypal' => 'Changed',
        ]);

        $this->assertSame($this->location_id, wp_get_post_parent_id($own_id));
        $this->assertEquals($this->group_id, get_post_meta($own_id, 'group_id', true));

        $this->assertSame('Church Hall', get_post($this->location_id)->post_title);
        $this->assertNotSame('Changed notes', get_post($this->location_id)->post_content);
        $this->assertSame('', get_post_meta($this->location_id, 'timezone', true));
        $this->assertNotSame('Changed notes', get_post($this->group_id)->post_content);
        $this->assertSame('RealGroup', get_post_meta($this->group_id, 'paypal', true));
        $this->assertSame('Jane Private', get_post_meta($this->group_id, 'contact_1_name', true), 'blank fields do not delete');
        $this->assertStringContainsString('tsml_shared_unchanged', apply_filters('redirect_post_location', 'post.php', $own_id));
    }

    public function test_no_warning_when_nothing_was_lost()
    {
        $own_id = $this->create_meeting($this->log_in('contributor'), 'draft');
        $this->save_meeting($own_id, ['paypal' => 'RealGroup']);
        $this->assertSame('post.php', apply_filters('redirect_post_location', 'post.php', $own_id));
    }

    public function shared_details()
    {
        return [['timezone'], ['region'], ['district']];
    }

    /**
     * @dataProvider shared_details
     */
    public function test_warning_when_one_shared_detail_was_not_changed($field)
    {
        $value = $field === 'timezone' ? 'Africa/Johannesburg' : self::factory()->term->create(['taxonomy' => 'tsml_' . $field]);
        $own_id = $this->create_meeting($this->log_in('contributor'), 'draft', $this->location_id, $this->group_id);
        $this->save_meeting($own_id, [$field => $value]);
        $this->assertSame('', get_post_meta($this->location_id, 'timezone', true));
        $this->assertEmpty(wp_get_object_terms($this->location_id, 'tsml_region'));
        $this->assertEmpty(wp_get_object_terms($this->group_id, 'tsml_district'));
        $this->assertStringContainsString('tsml_shared_unchanged', apply_filters('redirect_post_location', 'post.php', $own_id));

        // submitting what is already there loses nothing
        if ($field === 'timezone') {
            update_post_meta($this->location_id, 'timezone', $value);
        } else {
            wp_set_object_terms($field === 'region' ? $this->location_id : $this->group_id, $value, 'tsml_' . $field);
        }
        remove_all_filters('redirect_post_location');
        $this->save_meeting($own_id, [$field => $value]);
        $this->assertSame('post.php', apply_filters('redirect_post_location', 'post.php', $own_id));
    }

    /**
     * @dataProvider limited_roles
     */
    public function test_shared_group_id_is_not_changed_or_removed($role)
    {
        update_post_meta($this->group_id, 'external_group_id', '000123456');
        $own_id = $this->create_meeting($this->log_in($role), 'draft', $this->location_id, $this->group_id);

        // blank or the same id loses nothing
        foreach (['', '000123456'] as $value) {
            $this->save_meeting($own_id, ['external_group_id' => $value]);
            $this->assertSame('000123456', get_post_meta($this->group_id, 'external_group_id', true));
            $this->assertSame('post.php', apply_filters('redirect_post_location', 'post.php', $own_id));
        }

        $this->save_meeting($own_id, ['external_group_id' => '000999999']);
        $this->assertSame('000123456', get_post_meta($this->group_id, 'external_group_id', true));
        $this->assertStringContainsString('tsml_shared_unchanged', apply_filters('redirect_post_location', 'post.php', $own_id));
    }

    public function test_group_id_can_be_changed_by_editors_and_on_own_groups()
    {
        $this->log_in('editor');
        $this->save_meeting($this->meeting_id, ['external_group_id' => '000123456']);
        $this->assertSame('000123456', get_post_meta($this->group_id, 'external_group_id', true));

        $own_id = $this->create_meeting($this->log_in('contributor'), 'draft');
        $this->save_meeting($own_id, ['formatted_address' => self::OTHER_ADDRESS, 'group' => 'My Group', 'external_group_id' => '000222222']);
        $this->assertSame('000222222', get_post_meta(get_post_meta($own_id, 'group_id', true), 'external_group_id', true));
    }

    public function test_editors_can_change_shared_locations_and_groups()
    {
        $this->log_in('editor');
        $this->save_meeting($this->meeting_id, ['location' => 'New Hall', 'timezone' => 'Africa/Johannesburg', 'paypal' => 'NewGroup']);
        $this->assertSame('New Hall', get_post($this->location_id)->post_title);
        $this->assertSame('Africa/Johannesburg', get_post_meta($this->location_id, 'timezone', true));
        $this->assertSame('NewGroup', get_post_meta($this->group_id, 'paypal', true));
        $this->assertSame('', get_post_meta($this->group_id, 'contact_1_name', true));
    }

    public function test_contributors_can_create_and_refine_their_own_location_and_group()
    {
        $own_id = $this->create_meeting($this->log_in('contributor'), 'draft');
        $fields = ['formatted_address' => self::OTHER_ADDRESS, 'location' => 'My Hall', 'timezone' => 'Africa/Johannesburg', 'group' => 'My Group', 'paypal' => 'Mine'];
        $this->save_meeting($own_id, $fields);
        $location_id = wp_get_post_parent_id($own_id);
        $group_id = get_post_meta($own_id, 'group_id', true);
        $this->assertSame('My Hall', get_post($location_id)->post_title);
        $this->assertSame('Africa/Johannesburg', get_post_meta($location_id, 'timezone', true));
        $this->assertSame('Mine', get_post_meta($group_id, 'paypal', true));

        $this->save_meeting($own_id, array_merge($fields, ['location' => 'My Better Hall', 'paypal' => 'Better']));
        $this->assertSame('My Better Hall', get_post($location_id)->post_title);
        $this->assertSame('Better', get_post_meta($group_id, 'paypal', true));

        // once it's published, it's no longer theirs to change
        wp_set_current_user(1);
        $_POST = [];
        wp_publish_post($own_id);
        wp_set_current_user(get_post($own_id)->post_author);
        $this->assertFalse(tsml_can_edit_shared($group_id));
        $this->assertFalse(tsml_can_edit_shared($location_id));
    }

    public function test_authors_can_publish_and_edit_their_own_location_and_group()
    {
        $own_id = $this->create_meeting($this->log_in('author'), 'publish');
        $fields = ['formatted_address' => self::OTHER_ADDRESS, 'location' => 'My Hall', 'group' => 'My Group', 'paypal' => 'Mine'];
        $this->save_meeting($own_id, $fields);
        $this->save_meeting($own_id, array_merge($fields, ['location' => 'My Better Hall', 'paypal' => 'Better']));
        $this->assertSame('My Better Hall', get_post(wp_get_post_parent_id($own_id))->post_title);
        $this->assertSame('publish', get_post_status(wp_get_post_parent_id($own_id)));
        $this->assertSame('Better', get_post_meta(get_post_meta($own_id, 'group_id', true), 'paypal', true));
    }

    public function test_apply_to_location_only_moves_meetings_the_user_can_edit()
    {
        $own_id = $this->create_meeting($this->log_in('contributor'), 'draft', $this->location_id);
        $this->save_meeting($own_id, [
            'formatted_address' => self::OTHER_ADDRESS,
            'apply_address_to_location' => 'on',
            'group' => 'My Group',
            'apply_group_to_location' => 'on',
        ]);
        $this->assertSame($this->location_id, wp_get_post_parent_id($this->meeting_id));
        $this->assertEquals($this->group_id, get_post_meta($this->meeting_id, 'group_id', true));
        $this->assertNotSame($this->location_id, wp_get_post_parent_id($own_id));

        $this->log_in('editor');
        $this->save_meeting($this->meeting_id, ['formatted_address' => self::OTHER_ADDRESS, 'apply_address_to_location' => 'on']);
        $this->assertSame(wp_get_post_parent_id($own_id), wp_get_post_parent_id($this->meeting_id));
    }

    public function test_a_contributor_cannot_publish_a_draft_location()
    {
        wp_update_post(['ID' => $this->location_id, 'post_status' => 'draft']);
        $own_id = $this->create_meeting($this->log_in('contributor'), 'pending', $this->location_id);
        $_POST = [];
        add_action('post_updated', function () {
            $_POST['post_status'] = 'publish'; // what the request asked for, not what WordPress allowed
        }, 1);
        $statuses = [];
        add_action('transition_post_status', function ($new, $old, $post) use (&$statuses) {
            $statuses[$post->ID][] = $new;
        }, 10, 3);
        $this->save_meeting($own_id);
        $this->assertArrayNotHasKey($this->location_id, $statuses);
    }

    public function test_generated_title_is_sanitized()
    {
        $_POST = wp_slash(['location' => '<img src=x onerror=alert(1)>Hall', 'day' => '5', 'time' => '20:00']);
        $meeting_id = self::factory()->post->create(['post_type' => 'tsml_meeting', 'post_title' => '']);
        $this->assertStringStartsWith('Hall', get_post($meeting_id)->post_title);
        $this->assertStringNotContainsString('<', get_post($meeting_id)->post_title);
    }

    public function test_next_meetings_shortcode_escapes_names()
    {
        global $wpdb;
        update_post_meta($this->meeting_id, 'day', current_time('w'));
        update_post_meta($this->meeting_id, 'time', '23:59');
        // written directly, because WordPress would clean it
        $wpdb->update($wpdb->posts, ['post_title' => '<img src=x onerror=alert(1)>'], ['ID' => $this->meeting_id]);
        $wpdb->update($wpdb->posts, ['post_title' => '<b>Hall</b>'], ['ID' => $this->location_id]);
        clean_post_cache($this->meeting_id);
        clean_post_cache($this->location_id);
        tsml_cache_rebuild();

        $html = do_shortcode('[tsml_next_meetings]');
        $this->assertStringContainsString('&lt;img src=x', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringNotContainsString('<b>', $html);
    }
}
