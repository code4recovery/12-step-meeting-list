<?php

/**
 * Tests that regions and districts stop being listed once they have no published meetings.
 *
 * Public lists hide terms with a count of zero. The count is the number of published locations
 * (or groups) in the term, so it depends on locations following their meetings.
 */
class StaleRegionsTest extends WP_UnitTestCase
{
    private $region_id;
    private $location_id;

    public function set_up()
    {
        parent::set_up();

        // the deletion hook checks this permission
        wp_set_current_user(self::factory()->user->create(['role' => 'editor']));

        $this->region_id = self::factory()->term->create(['taxonomy' => 'tsml_region', 'name' => 'Castro']);
        $this->location_id = self::factory()->post->create(['post_type' => 'tsml_location']);
        wp_set_object_terms($this->location_id, $this->region_id, 'tsml_region');
    }

    public function tear_down()
    {
        $_POST = [];
        parent::tear_down();
    }

    private function create_meeting($status = 'publish')
    {
        return self::factory()->post->create([
            'post_type' => 'tsml_meeting',
            'post_status' => $status,
            'post_parent' => $this->location_id,
        ]);
    }

    // change a meeting's status from the meetings list
    private function bulk_edit_status($meeting_id, $status)
    {
        require_once ABSPATH . 'wp-admin/includes/post.php';
        bulk_edit_posts(['post_type' => 'tsml_meeting', 'post' => [$meeting_id], '_status' => $status]);
        $this->assertSame($status, get_post_status($meeting_id));
    }

    // the tests load admin_lists.php, but the plugin only does in the admin
    private function remove_admin_hooks($hooks)
    {
        global $wp_filter;
        foreach ($hooks as $hook) {
            foreach ($wp_filter[$hook]->callbacks as $priority => $callbacks) {
                foreach ($callbacks as $callback) {
                    $function = $callback['function'];
                    if ($function instanceof Closure && basename((new ReflectionFunction($function))->getFileName()) === 'admin_lists.php') {
                        remove_action($hook, $function, $priority);
                    }
                }
            }
        }
    }

    private function region_is_listed()
    {
        return in_array($this->region_id, get_terms(['taxonomy' => 'tsml_region', 'fields' => 'ids']));
    }

    public function test_deleting_the_last_meeting_removes_the_location_and_hides_the_region()
    {
        $first = $this->create_meeting();
        $last = $this->create_meeting();
        $this->assertTrue($this->region_is_listed());

        wp_delete_post($first, true);
        $this->assertNotNull(get_post($this->location_id), 'A location with a meeting left should be kept');
        $this->assertTrue($this->region_is_listed());

        wp_delete_post($last, true);
        $this->assertNull(get_post($this->location_id), 'An empty location should be deleted');
        $this->assertFalse($this->region_is_listed());
        $this->assertNotNull(get_term($this->region_id, 'tsml_region'), 'The region itself should be kept');
    }

    public function test_trashing_the_last_meeting_hides_the_region_until_it_is_published_again()
    {
        $meeting = $this->create_meeting();

        wp_trash_post($meeting);
        $this->assertSame('draft', get_post_status($this->location_id), 'The location should be kept, in case the meeting is restored');
        $this->assertFalse($this->region_is_listed());

        // WordPress restores posts as drafts
        wp_untrash_post($meeting);
        $this->assertFalse($this->region_is_listed());

        $this->bulk_edit_status($meeting, 'publish');
        $this->assertSame('publish', get_post_status($this->location_id));
        $this->assertTrue($this->region_is_listed());
    }

    public function test_emptying_old_trash_removes_the_location()
    {
        $meeting = $this->create_meeting();
        wp_trash_post($meeting);
        update_post_meta($meeting, '_wp_trash_meta_time', time() - DAY_IN_SECONDS * (EMPTY_TRASH_DAYS + 1));

        // WordPress does this in a scheduled task, with no user, and without the plugin's admin files
        wp_set_current_user(0);
        $this->remove_admin_hooks(['delete_post', 'deleted_post']);
        wp_scheduled_delete();

        $this->assertNull(get_post($meeting));
        $this->assertNull(get_post($this->location_id), 'An empty location should be deleted');
    }

    public function test_unpublishing_the_last_meeting_hides_the_region()
    {
        $meeting = $this->create_meeting();

        $this->bulk_edit_status($meeting, 'draft');

        $this->assertSame('draft', get_post_status($this->location_id));
        $this->assertFalse($this->region_is_listed());
    }

    public function test_removing_meetings_in_bulk_hides_the_region()
    {
        $meeting = $this->create_meeting();

        // as imports and data source removal do
        tsml_delete([$meeting]);
        tsml_delete_orphans();

        $this->assertFalse($this->region_is_listed());
    }

    public function test_a_count_that_is_already_wrong_is_corrected()
    {
        global $wpdb;
        $this->create_meeting();
        $empty = self::factory()->term->create(['taxonomy' => 'tsml_region', 'name' => 'Empty']);
        $wpdb->update($wpdb->term_taxonomy, ['count' => 5], ['term_id' => $empty]);
        clean_term_cache($empty, 'tsml_region');

        tsml_delete_orphans();

        $this->assertSame(0, get_term($empty, 'tsml_region')->count);
        $this->assertSame(1, get_term($this->region_id, 'tsml_region')->count);
    }

    public function test_deleting_the_last_meeting_of_a_group_hides_its_district()
    {
        $district = self::factory()->term->create(['taxonomy' => 'tsml_district', 'name' => 'District 6']);
        $group = self::factory()->post->create(['post_type' => 'tsml_group']);
        wp_set_object_terms($group, $district, 'tsml_district');
        $meeting = $this->create_meeting();
        update_post_meta($meeting, 'group_id', $group);

        wp_delete_post($meeting, true);

        $this->assertNull(get_post($group));
        $this->assertNotContains($district, get_terms(['taxonomy' => 'tsml_district', 'fields' => 'ids']));
    }

    public function test_an_unpublished_meeting_keeps_its_region_name()
    {
        $meeting = $this->create_meeting();
        $this->bulk_edit_status($meeting, 'draft');

        $this->assertSame('Castro', tsml_get_locations()[$this->location_id]['region']);
    }

    /**
     * @dataProvider no_region_values
     */
    public function test_clearing_a_meetings_region_hides_the_region($value)
    {
        global $tsml_nonce;
        $address = '573 Castro St, San Francisco, CA 94114, USA';
        update_post_meta($this->location_id, 'formatted_address', $address);
        $meeting = $this->create_meeting();

        $_POST = [
            'tsml_nonce' => wp_create_nonce($tsml_nonce),
            'post_type' => 'tsml_meeting',
            'post_status' => 'publish',
            'day' => '1',
            'time' => '19:00',
            'end_time' => '',
            'in_person' => 'yes',
            'location' => 'Community Center',
            'location_notes' => '',
            'formatted_address' => $address,
            'latitude' => '37.7609',
            'longitude' => '-122.4350',
            'timezone' => '',
            'conference_url_notes' => '',
            'conference_phone' => '',
            'conference_phone_notes' => '',
            'region' => $value,
            'group_status' => 'meeting',
        ];
        // the save handler compares against values a new meeting doesn't have yet
        @wp_update_post(['ID' => $meeting, 'post_title' => 'Monday Meeting']);

        $this->assertSame($this->location_id, get_post($meeting)->post_parent);
        $this->assertFalse(get_the_terms($this->location_id, 'tsml_region'));
        $this->assertFalse($this->region_is_listed());
    }

    public function no_region_values()
    {
        return [
            'the edit screen\'s "Region" option' => ['-1'],
            'an empty value' => [''],
        ];
    }
}
