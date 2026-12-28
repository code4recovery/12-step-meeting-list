<?php

/**
 * Tests for working through the import buffer in batches: the per-batch response,
 * the once-per-import tidy-up after the last batch, and the tsml_import AJAX endpoint.
 */
class ImportBatchTest extends WP_Ajax_UnitTestCase
{
    const ADDRESS = '82 Firmount Road, Goede Hoop, Cape Town, 7130, South Africa';

    public function set_up()
    {
        parent::set_up();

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

        $this->_setRole('administrator');
    }

    public function tear_down()
    {
        delete_option('tsml_import_buffer');
        delete_option('tsml_import_finalize_pending');
        unset($_POST['action'], $_POST['nonce']);
        parent::tear_down();
    }

    private function buffer_meetings($count)
    {
        $meetings = [];
        for ($i = 1; $i <= $count; $i++) {
            $meetings[] = [
                'name' => 'Batch Meeting ' . $i,
                'day' => 'Monday',
                'time' => '7:00 PM',
                'address' => self::ADDRESS,
                'types' => 'Open',
            ];
        }
        tsml_import_buffer_set(tsml_import_sanitize_meetings($meetings));
    }

    public function test_batch_with_meetings_remaining_skips_the_tidy_up()
    {
        $this->buffer_meetings(3);

        $response = tsml_import_buffer_next(2);

        $this->assertSame(1, $response['remaining']);
        $this->assertSame([], $response['errors']);
        $this->assertArrayNotHasKey('counts', $response);
        $this->assertCount(1, tsml_get_option_array('tsml_import_buffer'));
        $this->assertCount(2, tsml_get_all_meetings('publish'));
    }

    public function test_last_batch_runs_the_tidy_up_once()
    {
        $this->buffer_meetings(3);
        delete_option('tsml_types_in_use');

        tsml_import_buffer_next(2);
        $this->assertFalse(get_option('tsml_types_in_use'), 'types in use are not recalculated mid-import');

        $response = tsml_import_buffer_next(2);

        $this->assertSame(0, $response['remaining']);
        $this->assertSame(3, $response['counts']['meetings']);
        $this->assertSame(1, $response['counts']['locations']);
        $this->assertArrayHasKey('descriptions', $response);
        $this->assertFalse(get_option('tsml_import_buffer'));
        $this->assertContains('O', get_option('tsml_types_in_use'));
    }

    public function test_background_batches_can_tidy_up_every_time()
    {
        $this->buffer_meetings(3);

        $response = tsml_import_buffer_next(2, true);

        $this->assertSame(1, $response['remaining']);
        $this->assertSame(2, $response['counts']['meetings']);
    }

    public function test_one_location_is_shared_across_batches()
    {
        $this->buffer_meetings(3);

        tsml_import_buffer_next(1);
        tsml_import_buffer_next(1);
        tsml_import_buffer_next(1);

        $this->assertCount(1, tsml_get_all_locations(['publish', 'draft']));
    }

    public function test_completed_import_leaves_no_tidy_up_pending()
    {
        $this->buffer_meetings(3);

        tsml_import_buffer_next(2);
        $this->assertNotFalse(get_option('tsml_import_finalize_pending'));

        tsml_import_buffer_next(2);
        $this->assertFalse(get_option('tsml_import_finalize_pending'));
        $this->assertFalse(tsml_import_finalize_if_pending());
    }

    public function test_interrupted_last_batch_is_tidied_up_later()
    {
        $this->buffer_meetings(3);
        tsml_import_buffer_next(2);
        delete_option('tsml_types_in_use');

        // the last batch takes the rest of the buffer, then the request dies before the tidy-up
        delete_option('tsml_import_buffer');

        $this->assertTrue(tsml_import_finalize_if_pending());
        $this->assertFalse(get_option('tsml_import_finalize_pending'));
        $this->assertContains('O', get_option('tsml_types_in_use'));
    }

    public function test_no_early_tidy_up_while_meetings_are_waiting()
    {
        $this->buffer_meetings(3);
        tsml_import_buffer_next(2);

        $this->assertFalse(tsml_import_finalize_if_pending());
        $this->assertNotFalse(get_option('tsml_import_finalize_pending'));
    }

    public function test_ajax_import_requires_a_nonce()
    {
        $this->buffer_meetings(1);
        $_POST['action'] = 'tsml_import';

        try {
            $this->_handleAjax('tsml_import');
        } catch (WPAjaxDieContinueException $e) {
            // expected: wp_send_json() ends the request
        }

        $this->assertStringContainsString('Unauthorized', $this->_last_response);
        $this->assertCount(1, tsml_get_option_array('tsml_import_buffer'), 'nothing was imported');
    }

    public function test_ajax_import_with_nonce_imports_the_buffer()
    {
        global $tsml_nonce;
        $this->buffer_meetings(1);
        $_POST['action'] = 'tsml_import';
        $_POST['nonce'] = wp_create_nonce($tsml_nonce);

        try {
            $this->_handleAjax('tsml_import');
        } catch (WPAjaxDieContinueException $e) {
            // expected: wp_send_json() ends the request
        }

        $response = json_decode($this->_last_response, true);
        $this->assertSame(0, $response['remaining']);
        $this->assertSame(1, $response['counts']['meetings']);
    }
}
