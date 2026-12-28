<?php

/**
 * detect likely security challenge/interstitial responses
 *
 * Combines multiple signals (Cloudflare's cf-mitigated header, HTML content,
 * known challenge-page markers) rather than any single one, because headers
 * like cf-ray appear on ordinary error responses from proxied origins.
 *
 * @param array $response response array from wp_safe_remote_get()
 * @return bool
 */
function tsml_import_is_security_challenge_response($response)
{
    $status_code = (int) wp_remote_retrieve_response_code($response);
    if ($status_code >= 200 && $status_code <= 299) {
        return false;
    }

    $body = strtolower((string) wp_remote_retrieve_body($response));
    $content_type = strtolower((string) wp_remote_retrieve_header($response, 'content-type'));
    $cf_mitigated = strtolower((string) wp_remote_retrieve_header($response, 'cf-mitigated'));

    // explicit Cloudflare challenge signal
    if ($cf_mitigated === 'challenge') {
        return true;
    }

    // challenges are usually HTML interstitials, not feed payloads
    $is_html = (strpos($content_type, 'text/html') !== false)
        || (strpos($body, '<!doctype html') !== false)
        || (strpos($body, '<html') !== false);

    if (!$is_html) {
        return false;
    }

    // keep this list short and high-confidence
    $markers = [
        '/cdn-cgi/challenge-platform/',
        'cf-browser-verification',
        'checking your browser before accessing',
        'enable javascript and cookies to continue',
        'please enable cookies',
    ];

    foreach ($markers as $marker) {
        if (strpos($body, $marker) !== false) {
            return true;
        }
    }

    return false;
}

/**
 * inspect a data source HTTP response for transport and status errors
 *
 * Runs before any JSON parsing so that a security challenge or an error page
 * is reported as such, rather than surfacing as malformed JSON.
 *
 * @param mixed $response return value of wp_safe_remote_get()
 * @return string|null error message, or null when the body is worth parsing
 */
function tsml_import_response_error($response)
{
    if (is_wp_error($response)) {
        // translators: %s is the error reported by WordPress
        return sprintf(__('Could not reach the data source: %s.', '12-step-meeting-list'), $response->get_error_message());
    }

    if (!is_array($response)) {
        // translators: %s is the invalid response from the data source
        return sprintf(__('Invalid response: <pre>%s</pre>.', '12-step-meeting-list'), print_r($response, true));
    }

    $response_code = (int) wp_remote_retrieve_response_code($response);

    if ($response_code < 200 || $response_code > 299) {
        // security services answer automated requests with an HTML challenge instead of the feed
        if (tsml_import_is_security_challenge_response($response)) {
            // translators: %s is the HTTP status code
            return sprintf(__('The data source returned HTTP %s because a security service challenged the request. Whoever hosts the feed will need to allow requests from this server.', '12-step-meeting-list'), $response_code);
        }

        // translators: %1$s is the HTTP status code, %2$s is the HTTP status message
        return sprintf(__('The data source returned HTTP %1$s %2$s.', '12-step-meeting-list'), $response_code, wp_remote_retrieve_response_message($response));
    }

    if (empty($response['body'])) {
        return __('Data source gave an empty response, you might need to try again.', '12-step-meeting-list');
    }

    return null;
}

/**
 * trigger import of a data source to the import buffer
 *
 * @param mixed $data_source_url
 * @param mixed $data_source_name
 * @param mixed $data_source_parent_region_id
 * @return void
 */
function tsml_import_data_source($data_source_url, $data_source_name = '', $data_source_parent_region_id = 0)
{
    global $tsml_debug;

    $tsml_data_sources = tsml_get_option_array('tsml_data_sources');

    // sanitize URL, name, and parent region id
    $data_source_url = $imported_data_source_url = trim(esc_url_raw($data_source_url, ['http', 'https']));
    $data_source_name = sanitize_text_field($data_source_name);
    $data_source_parent_region_id = (int) $data_source_parent_region_id;

    // data source
    $current_data_source = array_key_exists($data_source_url, $tsml_data_sources) ? $tsml_data_sources[$data_source_url] : null;

    if ($current_data_source) {
        $data_source_name = $current_data_source['name'];
        $data_source_parent_region_id = $current_data_source['parent_region_id'];
    }

    // use c4r sheets service for Google Sheets URLs
    if (strpos($data_source_url, 'docs.google.com/spreadsheets') !== false) {
        $url_parts = explode('/', $data_source_url);
        $sheet_id = $url_parts[5];
        $imported_data_source_url = 'https://sheets.code4recovery.org/tsml/' . $sheet_id;
    }

    // initialize variables
    $import_meetings = $delete_meeting_ids = [];

    // try fetching
    $response = wp_safe_remote_get($imported_data_source_url, [
        'timeout' => 30,
        'sslverify' => false,
    ]);

    $response_error = tsml_import_response_error($response);

    if (!$response_error && ($meetings = json_decode($response['body'], true))) {
        // allow reformatting as necessary
        $meetings = tsml_import_sanitize_meetings($meetings, $imported_data_source_url, $data_source_parent_region_id);

        // actual meetings to import
        $import_meetings = [];

        // for new data sources we import every meeting, otherwise test for changed meetings
        if (!$current_data_source) {
            $import_meetings = $meetings;
            $current_data_source = [
                'status' => 'OK',
                'last_import' => current_time('timestamp'),
                'last_attempt' => current_time('timestamp'),
                'count_meetings' => 0,
                'name' => $data_source_name,
                'parent_region_id' => $data_source_parent_region_id,
                'type' => 'JSON',
            ];

            tsml_log(
                'data_source',
                __('Added', '12-step-meeting-list') . ' - ' . $data_source_name,
                // translators: %s is the number of meetings
                sprintf(__('%s meetings', '12-step-meeting-list'), count($import_meetings))
            );
        } else {
            // get updated feed import record set
            $change_log = tsml_import_get_changed_meetings($meetings, $data_source_url);

            tsml_log(
                'data_source',
                __('Updates queued', '12-step-meeting-list') . ' - ' . $data_source_name,
                // translators: %s is the number of updates
                sprintf(__('%s updates', '12-step-meeting-list'), count($change_log))
            );

            // drop meetings that weren't found in the import
            foreach ($change_log as $change) {
                $meeting = (array) $change['meeting'];
                // just avoiding bad returns
                if (empty($meeting)) {
                    continue;
                }
                $info = $change['info'];
                if ('remove' === $change['action']) {
                    // log meeting delete
                    tsml_log(
                        'import_meeting',
                        $info,
                        $data_source_name . ' - ' . $meeting['name'] . ' - ' . tsml_format_day_and_time($meeting['day'], $meeting['time'], ' @ ', true)
                    );
                    $delete_meeting_ids[] = $change['meeting_id'];
                } else {
                    $import_meetings[] = $meeting;
                }
            }

            if (count($delete_meeting_ids)) {
                tsml_delete($delete_meeting_ids);
            }

            tsml_delete_orphans();

            if (count($change_log) && $tsml_debug) {
                $message = tsml_import_build_change_report($change_log);
                tsml_alert($message, 'info');
            }
            // empty change log means we're up to date
            if (!count($change_log)) {
                tsml_alert(__('Your meeting list is already in sync with the feed.', '12-step-meeting-list'), 'success');
            }

            // update data source timestamp, and clear any error recorded by a previous attempt
            $current_data_source['last_import'] = current_time('timestamp');
            $current_data_source['last_attempt'] = $current_data_source['last_import'];
            $current_data_source['status'] = 'OK';
            unset($current_data_source['last_error']);
        }

        // import feed
        tsml_import_buffer_set($import_meetings, $data_source_url, $data_source_parent_region_id);

        // save data source configuration
        $tsml_data_sources[$data_source_url] = $current_data_source;
        update_option('tsml_data_sources', $tsml_data_sources);
    } else {
        // a usable response that failed to parse is the only case left to describe
        $error_msg = $response_error;
        if (!$error_msg) {
            switch (json_last_error()) {
                case JSON_ERROR_NONE:
                    $error_msg = __('JSON: no errors.', '12-step-meeting-list');
                    break;
                case JSON_ERROR_DEPTH:
                    $error_msg = __('JSON: Maximum stack depth exceeded.', '12-step-meeting-list');
                    break;
                case JSON_ERROR_STATE_MISMATCH:
                    $error_msg = __('JSON: Underflow or the modes mismatch.', '12-step-meeting-list');
                    break;
                case JSON_ERROR_CTRL_CHAR:
                    $error_msg = __('JSON: Unexpected control character found.', '12-step-meeting-list');
                    break;
                case JSON_ERROR_SYNTAX:
                    $error_msg = __('JSON: Syntax error, malformed JSON.', '12-step-meeting-list');
                    break;
                case JSON_ERROR_UTF8:
                    $error_msg = __('JSON: Malformed UTF-8 characters, possibly incorrectly encoded.', '12-step-meeting-list');
                    break;
                default:
                    $error_msg = __('JSON: Unknown error.', '12-step-meeting-list');
                    break;
            }
        }
        tsml_log('data_source_error', __('Import failed', '12-step-meeting-list') . ' - ' . $data_source_name, $error_msg);
        tsml_alert($error_msg, 'error');

        // record the failed attempt, otherwise last_import stays frozen at the last success and
        // tsml_auto_import_check() picks this same feed on every run, starving the other feeds
        if ($current_data_source) {
            $current_data_source['status'] = 'error';
            $current_data_source['last_error'] = $error_msg;
            $current_data_source['last_attempt'] = current_time('timestamp');
            $tsml_data_sources[$data_source_url] = $current_data_source;
            update_option('tsml_data_sources', $tsml_data_sources);
        }
    }
}

/**
 * pull a set of meetings from the import buffer to import
 *
 * @param int $limit How many meetings to import, default 25, max 50
 * @param bool $finalize_every_batch Tidy up after this batch even if meetings remain, so a slow
 *                                   background import shows its progress on the public site
 * @return array an array for the upstream AJAX call
 */
function tsml_import_buffer_next($limit = 25, $finalize_every_batch = false)
{
    global $tsml_custom_meeting_fields, $tsml_source_fields_map, $tsml_contact_fields, $tsml_import_fields, $tsml_entity_fields, $tsml_array_fields;

    $meetings = tsml_get_option_array('tsml_import_buffer');
    $tsml_data_sources = tsml_get_option_array('tsml_data_sources');
    $errors = $remaining = [];
    $limit = max(1, min(50, intval($limit)));

    // manage import buffer
    if (count($meetings) > $limit) {
        // slice off the first batch, save the remaining back to the import buffer
        $remaining = array_slice($meetings, $limit);
        update_option('tsml_import_buffer', $remaining);
        $meetings = array_slice($meetings, 0, $limit);
    } elseif (count($meetings)) {
        // take them all and remove the option (don't wait, to prevent an endless loop)
        delete_option('tsml_import_buffer');
    }

    // remember that a tidy-up is owed, so it still happens if this request dies before finishing
    if (count($meetings)) {
        update_option('tsml_import_finalize_pending', time(), false);
    }

    // get lookups, todo consider adding regions to this
    $locations = $groups = [];

    $all_locations = tsml_get_locations();
    foreach ($all_locations as $location) {
        $locations[$location['formatted_address']] = $location['location_id'];
    }
    $all_groups = tsml_get_all_groups();
    foreach ($all_groups as $group) {
        $groups[$group->post_title] = $group->ID;
        // passing post_modified and post_modified_gmt to wp_insert_post() below does not seem to work
    }
    //todo occasionally remove this to see if it is working
    add_filter('wp_insert_post_data', 'tsml_import_post_modified', 99, 2);

    // recalculate region and district term counts once at the end of the batch, not after every meeting
    wp_defer_term_counting(true);
    $data_source_parent_region_id = 0;

    foreach ($meetings as $meeting) {
        // if meeting id is passed, this is an update vs new meeting
        $meeting_id = intval(isset($meeting['ID']) ? $meeting['ID'] : 0);
        $data_source_url = array_key_exists('data_source', $meeting) ? $meeting['data_source'] : '';
        $data_source = array_key_exists($data_source_url, $tsml_data_sources) ? $tsml_data_sources[$data_source_url] : null;
        $data_source_name = $data_source ? $data_source['name'] : '';
        $is_new_meeting = !$meeting_id;

        // check address
        if (empty($meeting['formatted_address'])) {
            $errors[] = '<li value="' . $meeting['row'] . '">' .
                // translators: %s is the meeting name
                sprintf(__('No location information provided for <code>%s</code>.', '12-step-meeting-list'), $meeting['name']) .
                '</li>';
            continue;
        }

        // store incoming $tsml_source_fields_map fields for future comparisons: formatted_address, region, sub_region, slug
        foreach ($tsml_source_fields_map as $source_field => $field) {
            $meeting[$source_field] = isset($meeting[$field]) ? $meeting[$field] : '';
        }

        // geocode address
        $geocoded = tsml_geocode($meeting['formatted_address']);

        if (array_key_exists('status', $geocoded) && $geocoded['status'] == 'error') {
            $errors[] = '<li value="' . $meeting['row'] . '">' . $geocoded['reason'] . '</li>';
            continue;
        }

        if ($data_source_parent_region_id == 0 && $data_source) {
            $data_source_parent_region_id = intval($data_source['parent_region_id']) != -1 ? intval($data_source['parent_region_id']) : 0;
        }

        // try to guess region from geocode
        if (empty($meeting['region']) && !empty($geocoded['city'])) {
            $meeting['region'] = $geocoded['city'];
        }

        // add region to taxonomy if it doesn't exist yet
        if (!empty($meeting['region'])) {
            $args = ['parent' => $data_source_parent_region_id,];
            if (!$term = term_exists($meeting['region'], 'tsml_region', $args['parent'])) {
                $term = wp_insert_term($meeting['region'], 'tsml_region', $args);
            }
            $region_id = intval($term['term_id']);

            // can only have a subregion if you already have a region
            if (!empty($meeting['sub_region'])) {
                if (!$term = term_exists($meeting['sub_region'], 'tsml_region', $region_id)) {
                    $term = wp_insert_term($meeting['sub_region'], 'tsml_region', ['parent' => $region_id]);
                }
                $region_id = intval($term['term_id']);
            }
        }

        // handle group (can't have a group if group name not specified)
        if (empty($meeting['group'])) {
            $group_id = null;
        } else {
            // has group
            if (!array_key_exists($meeting['group'], $groups)) {
                $group_id = wp_insert_post([
                    'post_type' => 'tsml_group',
                    'post_status' => 'publish',
                    'post_title' => $meeting['group'],
                    'post_content' => empty($meeting['group_notes']) ? '' : $meeting['group_notes'],
                ]);
                $groups[$meeting['group']] = $group_id;
            } else {
                $group_id = $groups[$meeting['group']];
                wp_update_post([
                    'ID' => $group_id,
                    'post_content' => empty($meeting['group_notes']) ? '' : $meeting['group_notes'],
                ]);
            }

            // add district to taxonomy if it doesn't exist yet
            if (!empty($meeting['district'])) {
                if (!$term = term_exists($meeting['district'], 'tsml_district', 0)) {
                    $term = wp_insert_term($meeting['district'], 'tsml_district', 0);
                }
                $district_id = intval($term['term_id']);

                // can only have a subdistrict if you already have a district
                if (!empty($meeting['sub_district'])) {
                    if (!$term = term_exists($meeting['sub_district'], 'tsml_district', $district_id)) {
                        $term = wp_insert_term($meeting['sub_district'], 'tsml_district', ['parent' => $district_id]);
                    }
                    $district_id = intval($term['term_id']);
                }
                wp_set_object_terms($group_id, $district_id, 'tsml_district');
            } elseif (!$is_new_meeting) {
                wp_set_object_terms($group_id, null, 'tsml_district');
            }
        }

        // save location if not already in the database
        if (array_key_exists($geocoded['formatted_address'], $locations)) {
            $location_id = $locations[$geocoded['formatted_address']];
            wp_update_post([
                'ID' => $location_id,
                'post_title' => $meeting['location'],
                'post_content' => $meeting['location_notes'],
            ]);
        } else {
            $location_id = wp_insert_post([
                'post_title' => $meeting['location'],
                'post_type' => 'tsml_location',
                'post_content' => $meeting['location_notes'],
                'post_status' => 'publish',
            ]);
            $locations[$geocoded['formatted_address']] = $location_id;
        }
        if ($location_id) {
            update_post_meta($location_id, 'formatted_address', $geocoded['formatted_address']);

            // map pin: one placed manually on the source wins, then one placed manually here, then the geocoded position
            $custom_coordinates = tsml_import_custom_coordinates($meeting, $geocoded);

            // keep a pin placed manually, unless it came from this feed and the source has since removed it
            $pin_data_source = get_post_meta($location_id, 'custom_coordinates_data_source', true);
            $keep_pin = get_post_meta($location_id, 'use_custom_coordinates', true) === 'yes'
                && (!$pin_data_source || $pin_data_source !== $data_source_url);

            if ($custom_coordinates) {
                update_post_meta($location_id, 'latitude', $custom_coordinates['latitude']);
                update_post_meta($location_id, 'longitude', $custom_coordinates['longitude']);
                tsml_update_use_custom_coordinates($location_id, true, $data_source_url);
            } elseif (!$keep_pin) {
                update_post_meta($location_id, 'latitude', $geocoded['latitude']);
                update_post_meta($location_id, 'longitude', $geocoded['longitude']);
                tsml_update_use_custom_coordinates($location_id, false);
            }
            update_post_meta($location_id, 'approximate', $geocoded['approximate']);
            wp_set_object_terms($location_id, $region_id, 'tsml_region');
            // timezone
            if (!empty($meeting['timezone'])) {
                update_post_meta($location_id, 'timezone', $meeting['timezone']);
            } else {
                delete_post_meta($location_id, 'timezone');
            }
        }

        // save meeting to this location
        $options = [
            'post_title' => $meeting['name'],
            'post_type' => 'tsml_meeting',
            'post_status' => 'publish',
            'post_parent' => $location_id,
            'post_content' => trim($meeting['notes']), // not sure why recursive trim not catching this
            'post_modified' => $meeting['post_modified'],
            'post_modified_gmt' => $meeting['post_modified_gmt'],
            'post_author' => $meeting['post_author'],
        ];
        // if ID is included, this is a meeting update
        if ($meeting_id) {
            $options['ID'] = $meeting_id;
        }
        if (!empty($meeting['slug'])) {
            $options['post_name'] = $meeting['slug'];
        }
        // @TODO: check if $meeting_id is WP_Error / failed DB change
        $meeting_id = wp_insert_post($options);

        // log meeting
        $info = '';
        if (array_key_exists('last_import_note', $meeting)) {
            $info = $meeting['last_import_note'];
        } else {
            $info = $is_new_meeting ? __('Meeting added', '12-step-meeting-list') : __('Meeting updated', '12-step-meeting-list');
        }
        tsml_log('import_meeting', $info, array(
            'input' => $data_source_name . ' - ' . $meeting['name'] . ' - ' . tsml_format_day_and_time($meeting['day'], $meeting['time'], ' @ ', true),
            'meeting_id' => $meeting_id,
        ));

        // add day and time(s) if not appointment meeting
        if (!empty($meeting['time']) && (!empty($meeting['day']) || (string) $meeting['day'] === '0')) {
            update_post_meta($meeting_id, 'day', $meeting['day']);
            update_post_meta($meeting_id, 'time', $meeting['time']);
            update_post_meta($meeting_id, 'end_time', isset($meeting['end_time']) ? $meeting['end_time'] : '');
        }

        // add custom meeting fields if available
        $custom_meeting_fields = array_merge(
            ['types', 'data_source', 'conference_url', 'conference_url_notes', 'conference_phone', 'conference_phone_notes'],
            array_keys($tsml_source_fields_map),
            $tsml_import_fields,
            $tsml_entity_fields
        );
        if (!empty($tsml_custom_meeting_fields)) {
            $custom_meeting_fields = array_merge($custom_meeting_fields, array_keys($tsml_custom_meeting_fields));
        }
        foreach ($custom_meeting_fields as $key) {
            if (empty($meeting[$key])) {
                if (metadata_exists('post', $meeting_id, $key)) {
                    delete_post_meta($meeting_id, $key);
                }
            } else {
                update_post_meta($meeting_id, $key, $meeting[$key]);
            }
        }

        // Add Group Id and group specific info if applicable
        if (!empty($group_id)) {
            // link group to meeting
            update_post_meta($meeting_id, 'group_id', $group_id);
        }

        // handle contact information (could be meeting or group)
        $contact_entity_id = empty($group_id) ? $meeting_id : $group_id;
        $contact_meta = array();

        // the group's external id is only for groups
        if (!empty($group_id)) {
            $contact_meta['external_group_id'] = isset($meeting['group_id']) ? $meeting['group_id'] : '';
        }

        for ($i = 1; $i <= TSML_GROUP_CONTACT_COUNT; $i++) {
            foreach (['name', 'phone', 'email'] as $field) {
                $key = 'contact_' . $i . '_' . $field;
                $contact_meta[$key] = isset($meeting[$key]) ? $meeting[$key] : '';
            }
        }
        // update all contact fields (incoming blanks overwrite local blanks)
        foreach ($tsml_contact_fields as $contact_field => $field_type) {
            $value = isset($meeting[$contact_field]) ? $meeting[$contact_field] : '';
            if ('url' === $field_type) {
                $value = esc_url_raw($value, ['http', 'https']);
            }
            if ('date' === $field_type) {
                $date = strtotime($value);
                $value = ($date) ? date('Y-m-d', $date) : '';
            }
            $contact_meta[$contact_field] = $value;
        }
        // apply contact updates
        foreach ($contact_meta as $key => $value) {
            if (empty($value)) {
                if (metadata_exists('post', $contact_entity_id, $key)) {
                    delete_post_meta($contact_entity_id, $key);
                }
            } else {
                update_post_meta($contact_entity_id, $key, $value);
            }
        }
    }

    // remove post_modified thing added earlier
    remove_filter('wp_insert_post_data', 'tsml_import_post_modified', 99);

    // the term counts deferred above are recalculated here, once per batch
    wp_defer_term_counting(false);

    $response = [
        'errors' => $errors,
        'remaining' => count($remaining),
    ];

    // work that spans every meeting (orphan cleanup, counts, cache rebuild) runs once,
    // after the last batch, rather than after every batch
    if (!count($remaining) || $finalize_every_batch) {
        $response = array_merge($response, tsml_import_finalize());
    }

    return $response;
}

/**
 * run the tidy-up if an import's last batch was interrupted before it could
 * used: import page and the auto import cron
 *
 * @return bool whether the tidy-up ran
 */
function tsml_import_finalize_if_pending()
{
    if (!get_option('tsml_import_finalize_pending') || count(tsml_get_option_array('tsml_import_buffer'))) {
        return false;
    }
    tsml_import_finalize();
    return true;
}

/**
 * tidy up after the last batch of an import: remove orphans, refresh counts and rebuild caches
 * used: tsml_import_buffer_next()
 *
 * @return array counts, data sources and descriptions for the upstream AJAX call
 */
function tsml_import_finalize()
{
    // clean up orphaned locations & groups
    tsml_delete_orphans();

    // get latest counts
    $meetings = tsml_count_meetings();
    $locations = tsml_count_locations();
    $regions = tsml_count_regions();
    $groups = tsml_count_groups();

    // update the data source counts in the database
    $tsml_data_sources = tsml_get_option_array('tsml_data_sources');
    foreach ($tsml_data_sources as $url => $props) {
        $tsml_data_sources[$url]['count_meetings'] = count(tsml_get_data_source_ids($url));
    }
    update_option('tsml_data_sources', $tsml_data_sources);

    // update ths TSML cache
    tsml_cache_rebuild();

    // have to update the cache of types in use
    tsml_update_types_in_use();

    // update viewport biasing for geocoding
    tsml_bounds();

    // the tidy-up is done
    delete_option('tsml_import_finalize_pending');

    // now format the counts for JSON output
    foreach ($tsml_data_sources as $url => $props) {
        $tsml_data_sources[$url]['count_meetings'] = number_format($props['count_meetings']);
    }

    return [
        'counts' => compact('meetings', 'locations', 'regions', 'groups'),
        'data_sources' => $tsml_data_sources,
        'descriptions' => [
            // translators: %s is the number of meetings
            'meetings' => sprintf(_n('%s meeting', '%s meetings', $meetings, '12-step-meeting-list'), number_format_i18n($meetings)),
            // translators: %s is the number of locations
            'locations' => sprintf(_n('%s location', '%s locations', $locations, '12-step-meeting-list'), number_format_i18n($locations)),
            // translators: %s is the number of groups
            'groups' => sprintf(_n('%s group', '%s groups', $groups, '12-step-meeting-list'), number_format_i18n($groups)),
            // translators: %s is the number of regions
            'regions' => sprintf(_n('%s region', '%s regions', $regions, '12-step-meeting-list'), number_format_i18n($regions)),
        ],
    ];
}

/**
 * sanitize and import an array of meetings to an 'import buffer' (an wp_option that's iterated on progressively)
 * called from admin_import.php (both CSV and JSON)
 *
 * @param mixed $meetings
 * @param mixed $data_source_url
 * @param mixed $data_source_parent_region_id
 * @return void
 */
function tsml_import_buffer_set($meetings, $data_source_url = null, $data_source_parent_region_id = null)
{
    $tsml_data_sources = tsml_get_option_array('tsml_data_sources');

    /*
     * Most of the meeting transformation code has been extracted to a function so it can be executed early before the the Data Comparison code.
     * Only those feed records deemed to be out-of-sync with those already stored locally will be passed here. Google Sheets and CSV Imports do
     * not pass through the compare code and are passed here directly where the full meetings feed is transformed before updating.
     * */

    foreach ($meetings as $i => $meeting) {
        // If the meeting doesn't have a data_source, use the one from the function call
        $meeting_data_source = isset($meeting['data_source']) ? $meeting['data_source'] : '';
        if (empty($meeting_data_source)) {
            $meetings[$i]['data_source'] = $data_source_url;
        } else {
            // Check if this data sources is in our list of feeds
            if (!array_key_exists($meeting_data_source, $tsml_data_sources)) {
                // Not already there, so add it
                $tsml_data_sources[$meeting_data_source] = [
                    'status' => 'OK',
                    'last_import' => current_time('timestamp'),
                    'count_meetings' => 0,
                    'name' => parse_url($meeting_data_source, PHP_URL_HOST),
                    'parent_region_id' => $data_source_parent_region_id,
                    'type' => 'JSON',
                ];
            }
        }

        $meetings[$i]['data_source_parent_region_id'] = $data_source_parent_region_id;
    }

    // save data source configuration
    update_option('tsml_data_sources', $tsml_data_sources);

    // prepare import buffer in wp_options
    update_option('tsml_import_buffer', $meetings, false);
}

/**
 * Build output table to report on import changes
 * @param array   $change_log   Built from tsml_import_get_changed_meetings()
 * @param boolean $return_array Optionally return report as array
 * @return string|array
 */
function tsml_import_build_change_report($change_log, $return_array = false)
{
    global $tsml_days;
    $rows = [];
    $message = '<table style="width:100%;margin-bottom:10px;text-align:left;border:1px solid #dddddd;padding:8px;border-spacing:5px">';

    foreach ($change_log as $change_entry) {
        $meeting_id = isset($change_entry['meeting_id']) ? $change_entry['meeting_id'] : '';
        $meeting = (array) $change_entry['meeting'];
        $meeting_name = isset($meeting['name']) ? $meeting['name'] : $meeting['slug'];
        $meeting_day_val = intval(isset($meeting['day']) ? $meeting['day'] : -1);
        $meeting_day = isset($tsml_days[$meeting_day_val]) ? $tsml_days[$meeting_day_val] : '?';
        $meeting_time = isset($meeting['time']) ? tsml_format_time($meeting['time']) : '?';
        $info = isset($change_entry['info']) ? $change_entry['info'] : '';

        $permalink = get_permalink($meeting_id);
        if ($permalink !== false) {
            $meeting_name_linked = '<a href=' . $permalink . '>' . $meeting_name . '</a><br>';
        } else {
            $meeting_name_linked = $meeting_name;
        }
        if ($return_array) {
            $rows[] = [
                'date' => time(),
                'meeting_id' => $meeting_id,
                'meeting' => "$meeting_name - $meeting_day @ $meeting_time",
                'info' => $info,
            ];
        } else {
            $message .= '<tr><td>' . $meeting_name_linked . '  ' . $meeting_day . ' @ ' . $meeting_time . ' </td>' . '<td>' . $info . ' </td></tr>';
        }
    }
    $message .= '</table>';
    if ($return_array) {
        return $rows;
    }
    return $message;
}

/**
 * Checks a list of imported meetings for necessary import changes / updates
 *
 * @param array  $feed_meetings                array of feed meetings to test for changes
 * @param string $data_source_url              feed source url
 * @param int    $data_source_parent_region_id feed parent region id
 * @return array array of changes, including action (add, remove, update), meeting, and meeting_id if available
 */
function tsml_import_get_changed_meetings($feed_meetings, $data_source_url)
{
    $delete_meeting_ids = $source_meetings = $found_meeting_ids = [];
    $change_log = [];

    // get local meetings
    $data_source_ids = tsml_get_data_source_ids($data_source_url);
    sort($data_source_ids);

    // filter out all but the data source meetings
    $source_meetings = tsml_get_meetings(['data_source' => $data_source_url], false, true);

    // create array of database slugs for matching
    $meeting_slugs_map = array_column($source_meetings, 'slug', 'id');
    $meeting_ids = array_keys($meeting_slugs_map);

    // create another array of the database source_slugs for matching to the original slug which may be overriden by the importer
    $meeting_source_slugs_map = array_column($source_meetings, 'source_slug', 'id');

    // list changed and new meetings found in the data source feed
    foreach ($feed_meetings as $index => $feed_meeting) {
        $feed_meeting_slug = $source_meeting = $source_meeting_id = null;
        $feed_meeting['import_hash'] = tsml_get_import_hash($feed_meeting);

        if (empty($feed_meeting) || !is_array($feed_meeting)) {
            continue;
        }

        $feed_meeting_slug = isset($feed_meeting['slug']) ? $feed_meeting['slug'] : null;
        $source_meeting_id = array_search($feed_meeting_slug, $meeting_source_slugs_map);
        if (!$source_meeting_id) {
            $source_meeting_id = array_search($feed_meeting_slug, $meeting_slugs_map);
        }
        if ($source_meeting_id) {
            $source_meeting_index = array_search($source_meeting_id, $meeting_ids);
            $source_meeting = ($source_meeting_index !== false) ? $source_meetings[$source_meeting_index] : null;
        }
        // if we found a local meeting, compare for update need
        if ($source_meeting) {
            $source_meeting = (array) $source_meeting;
            $found_meeting_ids[] = $source_meeting['id'];

            // checked even when the hash matches, for pins published before this site could import them
            $map_pin_changed = tsml_import_map_pin_changed($source_meeting, $feed_meeting, $data_source_url);

            if (!empty($source_meeting['import_hash']) && $source_meeting['import_hash'] === $feed_meeting['import_hash'] && !$map_pin_changed) {
                continue;
            }

            $changed_fields = tsml_compare_meetings($source_meeting, $feed_meeting, true, true);

            // coordinates aren't compared above, so add a manually placed pin that moved
            if ($map_pin_changed) {
                $changed_fields = array_merge((array) $changed_fields, [__('Map pin', '12-step-meeting-list')]);
            }

            if (!empty($changed_fields)) {
                $feed_meeting['last_import'] = current_time('timestamp');
                $feed_meeting['last_import_note'] = __('Meeting updated', '12-step-meeting-list') . ': ' . implode(', ', $changed_fields);
                // add `ID` field to meeting to trigger an existing post update versus new post insert
                $feed_meeting['ID'] = $source_meeting_id;
                $change_log[] = array(
                    'meeting' => $feed_meeting,
                    'meeting_id' => $source_meeting_id,
                    'action' => 'update',
                    'info' => $feed_meeting['last_import_note'],
                );
            }
        } else {
            $feed_meeting['last_import'] = current_time('timestamp');
            $feed_meeting['last_import_note'] = __('Meeting added', '12-step-meeting-list');
            $change_log[] = array(
                'meeting' => $feed_meeting,
                'action' => 'add',
                'info' => $feed_meeting['last_import_note'],
            );
        }
    }

    // meetings to delete will be any we didn't find in feed
    $delete_meeting_ids = array_diff($meeting_ids, $found_meeting_ids);
    // add to change log
    foreach ($delete_meeting_ids as $delete_meeting_id) {
        $source_meeting_index = array_search($delete_meeting_id, $meeting_ids);
        $delete_meeting = ($source_meeting_index !== false) ? $source_meetings[$source_meeting_index] : null;
        $change_log[] = array(
            'meeting' => $delete_meeting,
            'meeting_id' => $delete_meeting_id,
            'action' => 'remove',
            'info' => __('Meeting removed', '12-step-meeting-list'),
        );
    }

    return $change_log;
}

/**
 * get the coordinates of a map pin the source placed manually, if usable on this site
 * used: tsml_import_buffer_next(), tsml_import_map_pin_changed()
 *
 * @param array $meeting meeting from the import
 * @param array|null $geocoded the result of tsml_geocode() for the meeting's address, looked up if not given
 * @return array|null latitude and longitude, or null to geocode instead
 */
function tsml_import_custom_coordinates($meeting, $geocoded = null)
{
    if (empty($meeting['use_custom_coordinates']) || $meeting['use_custom_coordinates'] !== 'yes') {
        return null;
    }
    if (!empty($meeting['approximate']) && $meeting['approximate'] === 'yes') {
        return null;
    }
    if (!isset($meeting['latitude'], $meeting['longitude'])) {
        return null;
    }

    // held to the same limit as a pin placed on this site, measured from where this site geocodes the address
    if ($geocoded === null) {
        if (empty($meeting['formatted_address'])) {
            return null;
        }
        $geocoded = tsml_geocode($meeting['formatted_address']);
    }
    if (empty($geocoded['approximate']) || $geocoded['approximate'] !== 'no') {
        return null;
    }
    if (!tsml_custom_coordinates_allowed($meeting['latitude'], $meeting['longitude'], $geocoded)) {
        return null;
    }
    return [
        'latitude' => floatval($meeting['latitude']),
        'longitude' => floatval($meeting['longitude']),
    ];
}

/**
 * check whether a feed meeting's manually placed map pin needs applying here, or removing
 * used: tsml_import_get_changed_meetings()
 *
 * @param array $local_meeting meeting as stored on this site
 * @param array $feed_meeting meeting from the feed
 * @param string $data_source_url
 * @return bool
 */
function tsml_import_map_pin_changed($local_meeting, $feed_meeting, $data_source_url)
{
    $local_pin = !empty($local_meeting['use_custom_coordinates']) && $local_meeting['use_custom_coordinates'] === 'yes';

    // the source placed the pin, so it changed unless this site already has the same one
    if ($feed_pin = tsml_import_custom_coordinates($feed_meeting)) {
        return !$local_pin
            || round(floatval($local_meeting['latitude']), 5) !== round($feed_pin['latitude'], 5)
            || round(floatval($local_meeting['longitude']), 5) !== round($feed_pin['longitude'], 5);
    }

    // the source removed a pin this site got from the same feed
    return $local_pin && !empty($local_meeting['location_id'])
        && get_post_meta($local_meeting['location_id'], 'custom_coordinates_data_source', true) === $data_source_url;
}

/**
 * filter workaround for setting post_modified dates
 * used in tsml_ajax_import
 *
 * @param mixed $data
 * @param mixed $postarr
 * @return mixed
 */
function tsml_import_post_modified($data, $postarr)
{

    if (!empty($postarr['post_modified'])) {
        $data['post_modified'] = $postarr['post_modified'];
    }
    if (!empty($postarr['post_modified_gmt'])) {
        $data['post_modified_gmt'] = $postarr['post_modified_gmt'];
    }
    return $data;
}

/**
 * function: translates a Meeting Guide format Google Sheet to proper format for import
 * used: tsml_import_buffer_set
 *
 * @param mixed $data
 * @return array
 */
function tsml_import_reformat_googlesheet($data)
{
    $meetings = [];

    $header = array_shift($data['values']);
    $header = array_map('sanitize_title_with_dashes', $header);
    $header = str_replace('-', '_', $header);
    $header_count = count($header);

    foreach ($data['values'] as $row) {
        // creates a meeting array with elements corresponding to each column header of the Google Sheet; updated for Google Sheets v4 API
        $meeting = [];
        for ($j = 0; $j < $header_count; $j++) {
            if (isset($row[$j])) {
                $meeting[$header[$j]] = $row[$j];
            }
        }

        array_push($meetings, $meeting);
    }

    return $meetings;
}

/**
 * return array of sanitized meetings
 * sanitizes imported meetings before processing
 *
 * @param mixed $meetings
 * @param mixed $data_source_url
 * @param mixed $data_source_parent_region_id
 * @return array|object
 */
function tsml_import_sanitize_meetings($meetings, $data_source_url = null, $data_source_parent_region_id = null)
{

    global $tsml_programs, $tsml_program, $tsml_days, $tsml_meeting_attendance_options, $tsml_contact_fields, $tsml_entity_fields, $tsml_array_fields;

    //track group fields and unique_group_values
    $group_fields = array_keys($tsml_contact_fields);
    for ($i = 1; $i <= TSML_GROUP_CONTACT_COUNT; $i++) {
        foreach (['name', 'phone', 'email'] as $field) {
            $group_fields[] = 'contact_' . $i . '_' . $field;
        }
    }
    $group_fields[] = 'group_notes';
    $group_fields[] = 'group_id';
    $groups = [];

    // track locations to normalize
    $locations = [];
    $location_fields = [
        'latitude',
        'longitude',
        'approximate',
        'use_custom_coordinates',
        'location',
        'location_notes',
        'timezone',
        'region',
    ];

    // track sanitized meeting slug counts
    $meeting_slugs = array();

    // handle requests to Google Sheets API (obsolete - remove on or after May 2025)
    if (strpos((string) $data_source_url, "sheets.googleapis.com") !== false) {
        tsml_alert(__('You can now add a Google Sheet directly to TSML. Please replace this feed with the Sheet URL. We will be dropping support for the Google Sheets API in a future release.', '12-step-meeting-list'), 'warning');
        $meetings = tsml_import_reformat_googlesheet($meetings);
    }

    // handle requests to C4R sheets service
    if (strpos((string) $data_source_url, "sheets.code4recovery.org/tsml") !== false) {
        if (count($meetings['warnings'])) {
            $warnings = __('The following issues were detected with this Google Sheet:', '12-step-meeting-list') . '</p><ol>' .
                implode(array_map(function ($warning) {
                    return '<li><a href="' . $warning['link'] . '">' . $warning['error'] . '</a>: ' .
                        implode(array_map(function ($value) {
                            return '<code>' . $value . '</code>';
                        }, $warning['value'])) .
                        '</li>';
                }, $meetings['warnings'])) .
                '</ol><p hidden>';
            tsml_alert($warnings, 'warning');
        }
        $meetings = $meetings['meetings'];
    }

    // allow theme-defined function to reformat data source import - issue #439
    if (function_exists('tsml_import_reformat')) {
        // phpcs:ignore
        $meetings = tsml_import_reformat($meetings);
    }

    // uppercasing for value matching later
    $upper_types = array_map('strtoupper', $tsml_programs[$tsml_program]['types']);
    $upper_days = array_map('strtoupper', $tsml_days);

    // fix legacy/alternate type names
    $type_aliases = [
        'aa' => [
            'SIGN LANGUAGE' => 'ASL',
            'OUTDOOR MEETING' => 'OUT',
            'STEP MEETING' => 'ST',
        ]
    ];

    // get users, keyed by username
    $users = [];
    foreach (get_users(['fields' => ['ID', 'user_login'],]) as $user) {
        $users[$user->user_login] = $user->ID;
    }

    $user_id = get_current_user_id();

    // convert the array to UTF-8
    if (function_exists('mb_detect_encoding')) {
        array_walk_recursive($meetings, function ($value) {
            if (!mb_detect_encoding((string) $value, 'utf-8', true)) {
                return (string) mb_convert_encoding($value, 'UTF-8', 'auto');
            }
            return $value;
        });
    }

    // feeds from older versions of this plugin have the group's post id here, as an integer. group ids are strings
    foreach ($meetings as $i => $meeting) {
        if (is_array($meeting) && isset($meeting['group_id']) && !is_string($meeting['group_id'])) {
            unset($meetings[$i]['group_id']);
        }
    }

    // trim and sanitize everything
    array_walk_recursive($meetings, function (&$value, $key) {
        // preserve <br>s as line breaks if present, otherwise clean up
        $value = preg_replace('/\<br(\s*)?\/?\>/i', PHP_EOL, (string) $value);
        $value = stripslashes($value);
        $value = trim($value);

        // turn "string" into string (only do if on both ends though)
        if ((substr($value, 0, 1) == '"') && (substr($value, -1) == '"')) {
            $value = trim(trim($value, '"'));
        }
        // sanitize
        if (tsml_string_ends($key, 'notes')) {
            $value = tsml_sanitize_text_area($value);
        } else {
            $value = sanitize_text_field($value);
        }

        return $value;
    });

    // check for any meetings with arrays of days and creates an individual meeting for each day in array
    $meetings_to_add = [];
    $indexes_to_remove = [];

    for ($i = 0; $i < count($meetings); $i++) {
        // figure out a singular slug from available sources, starting with 'slug' (of course)
        $meeting_slug = '';
        foreach (array('slug', 'post_name', 'ID', 'id', 'name', 'title', 'group', 'location') as $field) {
            if (isset($meetings[$i][$field])) {
                $meeting_slug = sanitize_title($meetings[$i][$field]);
            }
            if ($meeting_slug) {
                break;
            }
        }

        // if we have no slug at this point, something went wrong - remove the meeting and continue
        if (!$meeting_slug) {
            array_splice($meetings, $i, 1);
            --$i;
            continue;
        }

        // ensure every slug is unique for this import list
        if (isset($meeting_slugs[$meeting_slug])) {
            while (isset($meeting_slugs[$meeting_slug . '-' . $meeting_slugs[$meeting_slug]]) && $meeting_slugs[$meeting_slug] < 999) {
                $meeting_slugs[$meeting_slug]++;
            }
            $meeting_slug = $meeting_slug . '-' . $meeting_slugs[$meeting_slug]++;
        } else {
            $meeting_slugs[$meeting_slug] = 1;
        }
        $meetings[$i]['slug'] = $meeting_slug;

        if (isset($meetings[$i]['day']) && is_array($meetings[$i]['day'])) {
            array_push($indexes_to_remove, $i);
            foreach ($meetings[$i]['day'] as $single_day) {
                $temp_meeting = $meetings[$i];
                $temp_meeting['day'] = $single_day;
                $temp_meeting['slug'] = $meetings[$i]['slug'] . "-" . $single_day;
                array_push($meetings_to_add, $temp_meeting);
            }
        }
    }

    for ($i = 0; $i < count($indexes_to_remove); $i++) {
        unset($meetings[$indexes_to_remove[$i]]);
    }

    $meetings = array_merge($meetings, $meetings_to_add);

    // prepare array for import buffer
    $count_meetings = count($meetings);
    for ($i = 0; $i < $count_meetings; $i++) {
        // column aliases
        if (empty($meetings[$i]['postal_code']) && !empty($meetings[$i]['zip'])) {
            $meetings[$i]['postal_code'] = $meetings[$i]['zip'];
        }
        if (empty($meetings[$i]['name']) && !empty($meetings[$i]['meeting'])) {
            $meetings[$i]['name'] = $meetings[$i]['meeting'];
        }
        if (empty($meetings[$i]['location']) && !empty($meetings[$i]['location_name'])) {
            $meetings[$i]['location'] = $meetings[$i]['location_name'];
        }
        if (empty($meetings[$i]['time']) && !empty($meetings[$i]['start_time'])) {
            $meetings[$i]['time'] = $meetings[$i]['start_time'];
        }

        // if '@' is in address, remove it and everything after
        if (!empty($meetings[$i]['address']) && $pos = strpos($meetings[$i]['address'], '@')) {
            $meetings[$i]['address'] = trim(substr($meetings[$i]['address'], 0, $pos));
        }

        // if location name is missing, use address
        if (empty($meetings[$i]['location'])) {
            $meetings[$i]['location'] = empty($meetings[$i]['address']) ? __('Meeting Location', '12-step-meeting-list') : $meetings[$i]['address'];
        }

        // day can either be 0, 1, 2, 3 or Sunday, Monday, or empty
        if (isset($meetings[$i]['day']) && !array_key_exists($meetings[$i]['day'], $upper_days)) {
            $meetings[$i]['day'] = array_search(strtoupper($meetings[$i]['day']), $upper_days);
        }

        // sanitize time & day
        if (empty($meetings[$i]['time']) || ($meetings[$i]['day'] === false)) {
            $meetings[$i]['time'] = $meetings[$i]['end_time'] = $meetings[$i]['day'] = false; //by appointment

            // if meeting name missing, use location
            if (empty($meetings[$i]['name'])) {
                // translators: %s is the location name
                $meetings[$i]['name'] = sprintf(__('%s by Appointment', '12-step-meeting-list'), $meetings[$i]['location']);
            }
        } else {
            // if meeting name missing, use location, day, and time
            if (empty($meetings[$i]['name'])) {
                // translators: %1s is the location name, %2s is the day, %3s is the time
                $meetings[$i]['name'] = sprintf(__('%1$1s %2$2s at %3$3s', '12-step-meeting-list'), $meetings[$i]['location'], $tsml_days[$meetings[$i]['day']], $meetings[$i]['time']);
            }

            $meetings[$i]['time'] = tsml_format_time_reverse($meetings[$i]['time']);
            if (!empty($meetings[$i]['end_time'])) {
                $meetings[$i]['end_time'] = tsml_format_time_reverse($meetings[$i]['end_time']);
            }
        }

        // google prefers USA for geocoding
        if (!empty($meetings[$i]['country']) && $meetings[$i]['country'] == 'US') {
            $meetings[$i]['country'] = 'USA';
        }

        // build address
        if (empty($meetings[$i]['formatted_address'])) {
            $address = [];
            if (!empty($meetings[$i]['address'])) {
                $address[] = $meetings[$i]['address'];
            }
            if (!empty($meetings[$i]['city'])) {
                $address[] = $meetings[$i]['city'];
            }
            if (!empty($meetings[$i]['state'])) {
                $address[] = $meetings[$i]['state'];
            }
            if (!empty($meetings[$i]['postal_code'])) {
                if ((strlen($meetings[$i]['postal_code']) < 5) && ($meetings[$i]['country'] == 'USA')) {
                    $meetings[$i]['postal_code'] = str_pad($meetings[$i]['postal_code'], 5, '0', STR_PAD_LEFT);
                }
                $address[] = $meetings[$i]['postal_code'];
            }
            if (!empty($meetings[$i]['country'])) {
                $address[] = $meetings[$i]['country'];
            }
            $meetings[$i]['formatted_address'] = implode(', ', $address);
        }

        // notes
        if (empty($meetings[$i]['notes'])) {
            $meetings[$i]['notes'] = '';
        }
        if (empty($meetings[$i]['location_notes'])) {
            $meetings[$i]['location_notes'] = '';
        }
        if (empty($meetings[$i]['group_notes'])) {
            $meetings[$i]['group_notes'] = '';
        }

        // group id
        if (isset($meetings[$i]['group_id'])) {
            $meetings[$i]['group_id'] = tsml_sanitize_group_id($meetings[$i]['group_id']);
        }

        // updated
        if (empty($meetings[$i]['updated']) || (!$meetings[$i]['updated'] = strtotime($meetings[$i]['updated']))) {
            $meetings[$i]['updated'] = time();
        }
        $meetings[$i]['post_modified'] = date('Y-m-d H:i:s', $meetings[$i]['updated']);
        $meetings[$i]['post_modified_gmt'] = get_gmt_from_date($meetings[$i]['post_modified']);

        // author
        if (!empty($meetings[$i]['author']) && array_key_exists($meetings[$i]['author'], $users)) {
            $meetings[$i]['post_author'] = $users[$meetings[$i]['author']];
        } else {
            $meetings[$i]['post_author'] = $user_id;
        }

        // default region to city if not specified
        if (empty($meetings[$i]['region']) && !empty($meetings[$i]['city'])) {
            $meetings[$i]['region'] = $meetings[$i]['city'];
        }

        // sanitize types (they can be Closed or C)
        if (empty($meetings[$i]['types'])) {
            $meetings[$i]['types'] = [];
        }
        $types = $meetings[$i]['types'];
        if (is_string($types)) {
            $types = explode(',', $types);
        }
        $meetings[$i]['types'] = $unused_types = [];
        foreach ($types as $type) {
            $type = trim($type);
            $upper_type = strtoupper($type);
            if (!$type) {
                continue;
            }
            if (in_array($upper_type, array_map('strtoupper', array_keys($upper_types)))) {
                $meetings[$i]['types'][] = $type;
            } elseif (in_array($upper_type, array_values($upper_types))) {
                $meetings[$i]['types'][] = array_search($upper_type, $upper_types);
            } elseif (array_key_exists($tsml_program, $type_aliases) && array_key_exists($upper_type, $type_aliases[$tsml_program])) {
                $meetings[$i]['types'][] = $type_aliases[$tsml_program][$upper_type];
            } else {
                $unused_types[] = $type;
            }
        }

        // if a meeting is both open and closed, make it closed
        if (in_array('C', $meetings[$i]['types']) && in_array('O', $meetings[$i]['types'])) {
            $meetings[$i]['types'] = array_diff($meetings[$i]['types'], ['O']);
        }

        // If Conference URL, validate; or if phone, force 'ONL' type, else remove 'ONL'
        $meetings[$i]['types'] = array_values(array_diff($meetings[$i]['types'], ['ONL']));
        if (!empty($meetings[$i]['conference_url'])) {
            $url = esc_url_raw($meetings[$i]['conference_url'], ['http', 'https']);
            if (tsml_conference_provider($url)) {
                $meetings[$i]['conference_url'] = $url;
                $meetings[$i]['types'][] = 'ONL';
            } else {
                $meetings[$i]['conference_url'] = null;
                $meetings[$i]['conference_url_notes'] = null;
            }
        }
        if (!empty($meetings[$i]['conference_phone']) && empty($meetings[$i]['conference_url'])) {
            $meetings[$i]['types'][] = 'ONL';
        }
        if (empty($meetings[$i]['conference_phone'])) {
            $meetings[$i]['conference_phone_notes'] = null;
        }

        // Clean up attendance options
        if (!empty($meetings[$i]['attendance_option'])) {
            $meetings[$i]['attendance_option'] = trim(strtolower($meetings[$i]['attendance_option']));
            if (!array_key_exists($meetings[$i]['attendance_option'], $tsml_meeting_attendance_options)) {
                $meetings[$i]['attendance_option'] = '';
            }
        }

        // make sure we're not double-listing types
        $meetings[$i]['types'] = array_unique($meetings[$i]['types']);

        // clean up
        foreach (['address', 'city', 'state', 'postal_code', 'country', 'updated'] as $key) {
            if (isset($meetings[$i][$key])) {
                unset($meetings[$i][$key]);
            }
        }

        // sanitize timezone if present
        if (!empty($meetings[$i]['timezone'])) {
            // make an attempt to find timezone
            $timezone = tsml_timezone_parse($meetings[$i]['timezone']);
            if ($timezone) {
                $meetings[$i]['timezone'] = $timezone;
            } else {
                unset($meetings[$i]['timezone']);
            }
        }

        // collect group values
        if (!empty($meetings[$i]['group'])) {
            $group = $meetings[$i]['group'];
            if (!isset($groups[$group])) {
                $groups[$group] = array();
            }
            // currently first group value wins
            foreach ($group_fields as $group_field) {
                if (!empty($meetings[$i][$group_field]) && !isset($groups[$group][$group_field])) {
                    $groups[$group][$group_field] = $meetings[$i][$group_field];
                }
            }
        }

        // collect location values
        if (!empty($meetings[$i]['formatted_address'])) {
            $formatted_address = $meetings[$i]['formatted_address'];
            if (!isset($locations[$formatted_address])) {
                $locations[$formatted_address] = array();
            }
            foreach ($location_fields as $location_field) {
                if (!empty($meetings[$i][$location_field]) && !isset($locations[$formatted_address][$location_field])) {
                    $locations[$formatted_address][$location_field] = $meetings[$i][$location_field];
                }
            }
        }

        // cleanup entity fields
        foreach ($tsml_entity_fields as $field) {
            if (isset($meetings[$i][$field])) {
                // feedback_emails is an array
                if (in_array($field, $tsml_array_fields, true)) {
                    $meetings[$i][$field] = array_values((array) $meetings[$i][$field]);
                } else {
                    $meetings[$i][$field] = substr(trim(strval($meetings[$i][$field])), 0, 100);
                }
            }
        }

        // preserve row number for errors later
        $meetings[$i]['row'] = $i + 2;
    }

    // normalize group fields across potentially blank rows
    foreach ($meetings as $i => $meeting) {
        $group = isset($meeting['group']) ? $meeting['group'] : '';
        if ($group && isset($groups[$group])) {
            foreach ($groups[$group] as $field => $value) {
                $meetings[$i][$field] = $value;
            }
        }
        $formatted_address = isset($meeting['formatted_address']) ? $meeting['formatted_address'] : '';
        if ($formatted_address && isset($locations[$formatted_address])) {
            foreach ($locations[$formatted_address] as $field => $value) {
                $meetings[$i][$field] = $value;
            }
        }
    }

    // allow user-defined function to filter the meetings (for gal-aa.org)
    if (function_exists('tsml_import_filter')) {
        $meetings = array_filter($meetings, 'tsml_import_filter');
    }

    return $meetings;
}

/**
 * remove what's left of the retired change detection feature: daily scans and the per-feed setting
 * used: upgrade check in admin_meeting.php
 *
 * @return void
 */
function tsml_import_remove_change_detection()
{
    if (function_exists('wp_unschedule_hook')) {
        wp_unschedule_hook('tsml_scan_data_source');
    }

    $tsml_data_sources = tsml_get_option_array('tsml_data_sources');
    if (empty($tsml_data_sources)) {
        return;
    }
    foreach ($tsml_data_sources as $url => $data_source) {
        if (is_array($data_source)) {
            unset($tsml_data_sources[$url]['change_detect']);
        }
    }
    update_option('tsml_data_sources', $tsml_data_sources);
}

/**
 * ensure cron event is scheduled when tsml_auto_import setting changes
 *
 * @param null|boolean $onoff Force schedule or unscheduling cron event (default use $tsml_auto_import setting)
 * @return void
 */
function tsml_import_cron_check($onoff = null)
{
    global $tsml_auto_import;

    $timestamp = wp_next_scheduled('tsml_auto_import');

    if ((!$tsml_auto_import || false === $onoff) && $timestamp) {
        wp_unschedule_event($timestamp, 'tsml_auto_import');
    }

    if (($tsml_auto_import || true === $onoff) && !$timestamp) {
        wp_schedule_event(time(), 'ten_minutes', 'tsml_auto_import');
    }
}

add_action('tsml_auto_import', 'tsml_auto_import_check');
function tsml_auto_import_check()
{

    //  1. If buffer has meetings to import, pull next 10
    $meetings = tsml_get_option_array('tsml_import_buffer');
    if (tsml_import_finalize_if_pending()) {
        // an import's last batch was interrupted, and its tidy-up is now done
    } elseif (count($meetings)) {
        // cron batches are minutes apart, so refresh the public list after each one
        tsml_import_buffer_next(10, true);
    } else {
        //  2. If any data source hasn't been refreshed in last 24 hours, queue up oldest
        $oldest_data_source_url = null;
        $oldest_data_source_last_import = null;
        $cutoff = time() - (24 * 60 * 60); // 24 hours ago
        $tsml_data_sources = tsml_get_option_array('tsml_data_sources');

        foreach ($tsml_data_sources as $data_source_url => $data_source) {
            $last_import = intval(isset($data_source['last_import']) ? $data_source['last_import'] : 0);
            $last_attempt = intval(isset($data_source['last_attempt']) ? $data_source['last_attempt'] : 0);

            // rotate on the last attempt rather than the last success, so an unreachable feed
            // waits its turn like every other feed instead of blocking the queue
            $last_try = max($last_import, $last_attempt);

            if ($cutoff > $last_try && (!$oldest_data_source_last_import || $last_try < $oldest_data_source_last_import)) {
                $oldest_data_source_last_import = $last_try;
                $oldest_data_source_url = $data_source_url;
            }
        }
        if ($oldest_data_source_url) {
            tsml_import_data_source($oldest_data_source_url);
        }
    }
}
