jQuery(function ($) {
	//show an import problem in the error list, with an optional button after it
	function showImportError(message, $action) {
		var $errors = $('#tsml_import_errors');
		if ($errors.hasClass('hidden')) $errors.removeClass('hidden');
		$errors.append(
			$('<li>')
				.text(message + ' ')
				.append($action)
		);
	}

	//recursively run import
	function runImport() {
		$.post(tsml.ajaxurl, {action: 'tsml_import', nonce: tsml.nonce}, null, 'json')
			.done(function (data) {
				//update progress bar
				var $progress = $('body.tsml_meeting_page_import div#tsml_import_progress');
				var total = $progress.attr('data-total');
				var percentage = Math.floor(((total - data.remaining) / total) * 95) + 5 + '%';
				$progress.find('.progress-bar').css({width: percentage}).text(percentage);

				//update the counts on the right (sent with the last batch)
				if (data.counts) {
					var $counts = $('#tsml_counts');
					var types = ['meetings', 'locations', 'groups', 'regions'];
					for (var i = 0; i < types.length; i++) {
						var type = types[i];
						if (data.counts[type] > 0) {
							if ($counts.hasClass('hidden')) $counts.removeClass('hidden');
							var $li = $counts.find('li.' + type);
							if ($li.hasClass('hidden')) $li.removeClass('hidden');
							$li.text(data.descriptions[type]);
						}
					}
				}

				//update the counts in the data sources
				if (data.data_sources) {
					$.each(data.data_sources, function (url, props) {
						$('tr[data-source="' + url + '"] td.count_meetings').text(props.count_meetings);
					});
				}

				//if there are errors, display message and append them to it
				if (data.errors && data.errors.length) {
					var $errors = $('#tsml_import_errors');
					if ($errors.hasClass('hidden')) $errors.removeClass('hidden');
					for (var j = 0; j < data.errors.length; j++) $errors.append(data.errors[j]);
				}

				//if there are more to import, go again
				if (data.remaining) runImport();
			})
			.fail(function (jqxhr, textStatus, error) {
				console.warn(textStatus, error);

				//don't retry on our own: a proxy timeout can leave the batch still running on the server,
				//and starting the next batch alongside it could create duplicate locations or groups
				var detail = jqxhr.status ? jqxhr.status + ' ' + (error || textStatus) : textStatus;
				var $resume = $('<button type="button" class="button">')
					.text(tsml.strings.import_resume)
					.on('click', function () {
						$(this).closest('li').remove();
						runImport();
					});
				showImportError(tsml.strings.import_failed.replace('%s', detail), $resume);
			});
	}

	//import & settings page
	if ($('div#tsml_import_progress').length) {
		$('div#tsml_import_progress div.progress-bar').css({width: '5%'});
		$('#tsml_import_errors').addClass('hidden');
		runImport();
	}

    // import log page
	const $filter = $('#filter_type');
    if ($filter.length) {
        $filter.on('change',() => {
            const type = $filter.val();
            const url = new URL(window.location);
			if (type) {
				url.searchParams.set('filter_type', $filter.val());
			} else if (url.searchParams.has('filter_type')) {
				url.searchParams.delete('filter_type');
			}
			window.location = url.toString();
        });
    }

	//delete data source or email contact
	$('table form span').on('click', function () {
		const feedName = $(this).parents('[data-source]').find('[data-source-name]').text().trim();
        if (confirm(`Remove the ${feedName} feed?`)) {
            $(this).parent().trigger('submit');
        }
	});

	//meeting add / edit page
	var $post_type = $('input#post_type');
	if ($post_type.length && $post_type.val() == 'tsml_meeting') {
		//make sure geocoding is finished (basic form validation)
		var form_valid = true;

        var $form = $('form#post');
        $form.errorMsg = $('.tsml-form-errors');
        var $fields = {
            day:               $form.find('select#day'),
            time:              $form.find('input#time'),
            end_time:          $form.find('input#end_time'),
            types:             $form.find('input[name="types[]"]'),
            conference_url:    $form.find('input#conference_url'),
            conference_phone:  $form.find('input#conference_phone'),
            in_person:         $form.find('input[name=in_person]'),
            location:          $form.find('input#location'),
            location_notes:    $form.find('textarea[name=location_notes]'),
            formatted_address: $form.find('input#formatted_address'),
            approximate:       $form.find('input#approximate'),
            latitude:          $form.find('input[name=latitude]'),
            longitude:         $form.find('input[name=longitude]'),
            use_custom_coordinates: $form.find('input[name=use_custom_coordinates]'),
            custom_coordinates: $form.find('input#custom_coordinates'),
            timezone:          $form.find('select[name=timezone]'),
			group:             $form.find('input#group'),
			external_group_id: $form.find('input#external_group_id'),
			group_notes:       $form.find('textarea[name=group_notes]'),
			group_status:      $form.find('input[name="group_status"]'),
            region:            $form.find('select[name=region]'),
            district:          $form.find('select[name=district]'),
            website:           $form.find('input[name=website]'),
            email:             $form.find('input[name=email]'),
            phone:             $form.find('input[name=phone]'),
            contact_1_name:    $form.find('input[name=contact_1_name]'),
            contact_1_email:   $form.find('input[name=contact_1_email]'),
            contact_1_phone:   $form.find('input[name=contact_1_phone]'),
            contact_2_name:    $form.find('input[name=contact_2_name]'),
            contact_2_email:   $form.find('input[name=contact_2_email]'),
            contact_2_phone:   $form.find('input[name=contact_2_phone]'),
            contact_3_name:    $form.find('input[name=contact_3_name]'),
            contact_3_email:   $form.find('input[name=contact_3_email]'),
            contact_3_phone:   $form.find('input[name=contact_3_phone]'),
            mailing_address:   $form.find('input[name=mailing_address]'),
            venmo:             $form.find('input[name=venmo]'),
            square:            $form.find('input[name=square]'),
            paypal:            $form.find('input[name=paypal]'),
            homegroup_online:  $form.find('input[name=homegroup_online]'),
            last_contact:      $form.find('input[name=last_contact]'),
        };

        // set a state for $fields 
        //    state: loading, error, warning
        //    code:  a code that corresponds with a field <small data-message> attribute
        $.fn.setState = function(state, code) {
            const $field = $(this);
            let errorMsg = null;
            $field.siblings('[data-message]').removeClass('show');
            $field.removeClass('error warning');
            if (-1 === ['warning','loading','error'].indexOf(state)) {
                state = '';
            }
            $field.data('state', state);
            if ('error' === state || 'warning' === state) {
                $field.addClass(state);
                if (code) {
                    let $error = $field.siblings('[data-message=' + code + ']');
                    $error.addClass('show');
                    errorMsg = $error[0] || null;
                }
            }
            $field[0].errorMsg = errorMsg;
            updateFormState();
            return this;
        };
        // clear state, meaning the field is good
        $.fn.clearState = function() {
            return $(this).setState();
        }

        // after field states update, toggle publish button
        function updateFormState() {
            const pendingFields = [];
            const errorFields = [];
            
            Object.values($fields).forEach($field => {
                const state = $field.data('state');
                const el = $field[0];
                if ('loading' === state) {
                    pendingFields.push(el)
                }
                if ('error' === state && el.errorMsg) {
                    errorFields.push(el);
                }
            });
            form_valid = !pendingFields.length && !errorFields.length;
            $('#publish').toggleClass('disabled', !form_valid);
            
            // update form error message
            $form.errorMsg.toggle(!!errorFields.length);
            if (errorFields.length) {
                const $ul = $form.errorMsg.find('ul');
                $ul.html('');
                errorFields.forEach(errorField => {
                    if (errorField.errorMsg?.innerText) {
                        const $li = $(`<li>
                            <a href="#${errorField.id}">${errorField.errorMsg.innerText}</a>
                        </li>`);
                        $ul.append($li);                  
                    }
                })            
            }
        }

		// Hide all errors/warnings
		function resetClasses() {
			$fields.formatted_address.removeClass('error');
			$fields.location.removeClass('warning');
			$fields.formatted_address.removeClass('warning');
		}

		$form.on('submit', function () {
			return form_valid;
		});

		//show more types
		$('.toggle_more').on('click', 'a', function (e) {
			e.preventDefault();
			$(this).closest('.checkboxes').toggleClass('showing_more');
		});

		//day picker
		$fields.day.on('change', function () {
			var val = $(this).val();
			// If a day is selected, not Appointment
			if (val) {
				$fields.time.removeAttr('disabled');
				$fields.end_time.removeAttr('disabled');
				// Put a value in time and end_time if they don't already have a value
				if (!$fields.time.val()) {
					$fields.time.val('00:00').timepicker();
					$fields.end_time.val('01:00').timepicker();
				}
			} else {
				// Appointment is sellected
				$fields.time.attr('data-value', $fields.time.val()).val('').attr('disabled', 'disabled');
				$fields.end_time.attr('data-value', $fields.end_time.val()).val('').attr('disabled', 'disabled');
			}
		});

		//time pickeres
		$('input.time').timepicker();

		//auto-suggest end time (todo maybe think about using moment for this)
		$fields.time.on('change', function () {
			//get time parts
			var parts = $(this).val().split(':');
			if (parts.length !== 2) return;
			var hours = parts[0] - 0;
			var parts = parts[1].split(' ');
			if (parts.length !== 2) return;
			var minutes = parts[0];
			var ampm = parts[1];

			//increment hour
			if (hours == 12) {
				hours = 1;
			} else {
				hours++;
				if (hours == 12) {
					ampm = ampm == 'am' ? 'pm' : 'am';
				}
			}
			hours += '';

			//set field value
			$fields.end_time.val(hours + ':' + minutes + ' ' + ampm);
		});

		//types checkboxes: ensure not both open and closed
        $fields.types.on('change', function () {
			if (
				$fields.types.filter('[value="C"]').prop('checked') &&
				$fields.types.filter('[value="O"]').prop('checked')
			) {
				if ($(this).val() == 'C') {
					$fields.types.filter('[value="O"]').prop('checked', false);
				} else {
					$fields.types.filter('[value="C"]').prop('checked', false);
				}
			}
		});

		// location typeahead
		$.getJSON(tsml.ajaxurl + '?action=tsml_locations', function (data) {
			$fields.location.autocomplete({
				source: data,
				minLength: 1,
				select: function ($e, selected) {
					var location = selected.item;
					if (tsml.debug) console.log('Location: ', location);
					$fields.formatted_address.val(location.formatted_address).trigger('change');
					$fields.latitude.val(location.latitude);
					$fields.longitude.val(location.longitude);
					$('select[name=region] option[value=' + location.region + ']').prop('selected', true);
					$fields.location_notes.val(location.notes);
					$fields.timezone.val(location.timezone);
				}
			});
		});

		// group typeahead
		$.getJSON(tsml.ajaxurl + '?action=tsml_groups', function (data) {
			$fields.group.autocomplete({
				source: data,
				minLength: 1,
				select: function ($e, selected) {
					var group = selected.item;
					if (tsml.debug) console.log('Selected: ', selected);
					$fields.district.val(group.district);
					$fields.website.val(group.website);
					$fields.email.val(group.email);
					$fields.phone.val(group.phone);
					$fields.contact_1_name.val(group.contact_1_name);
					$fields.contact_1_email.val(group.contact_1_email);
					$fields.contact_1_phone.val(group.contact_1_phone);
					$fields.contact_2_name.val(group.contact_2_name);
					$fields.contact_2_email.val(group.contact_2_email);
					$fields.contact_2_phone.val(group.contact_2_phone);
					$fields.contact_3_name.val(group.contact_3_name);
					$fields.contact_3_email.val(group.contact_3_email);
					$fields.contact_3_phone.val(group.contact_3_phone);
					$fields.mailing_address.val(group.mailing_address);
					$fields.venmo.val(group.venmo);
					$fields.last_contact.val(group.last_contact);
					$fields.group_notes.val(group.notes);
					$fields.external_group_id.val(group.external_group_id);
					$fields.external_group_id.validate();
				}
			});
		});

		$fields.group_status.on('change', function () {
			$('#contact-type').attr('data-type', $(this).val());
			if ($(this).val() == 'meeting') {
				$fields.group.val('');
				$fields.group_notes.val('');
				$fields.external_group_id.val('');
				$fields.external_group_id.validate();
				$fields.district.val('');
				$('.apply_group_to_location').addClass('hidden');
			}
		});

		$fields.group.on('change', function () {
			$('div#group .apply_group_to_location').removeClass('hidden');
		});

		//map pin: the hidden latitude and longitude fields are what gets saved
		var pin_position = {latitude: $fields.latitude.val(), longitude: $fields.longitude.val()};
		var geocoded_position = null;
		//a manually placed pin belongs to the address it was placed for
		var resolved_address = $fields.use_custom_coordinates.prop('checked') ? $fields.formatted_address.attr('data-original-value') : null;
		//how far a manually placed pin can be from where the address puts it, in metres
		var max_distance = parseFloat(tsml.custom_coordinates_max_distance_meters);
		var limit_circle = null;

		//move the pin, keeping the hidden fields, coordinates field and map in sync
		function setPin(latitude, longitude, approximate) {
			pin_position = {latitude: latitude, longitude: longitude};
			$fields.latitude.val(latitude);
			$fields.longitude.val(longitude);
			$fields.custom_coordinates.val(latitude + ', ' + longitude).clearState();
			//the map hides approximate pins
			createMap(false, {0: $.extend({approximate: approximate}, pin_position)});
			updatePinDragging();
			//eg a saved pin, after the address has been geocoded to somewhere else
			if ($fields.use_custom_coordinates.prop('checked') && !pinWithinLimit(latitude, longitude)) {
				$fields.custom_coordinates.setState('error', 2);
			}
		}

		//whether a manually placed pin is close enough to where the address puts it
		function pinWithinLimit(latitude, longitude) {
			//nothing to measure from until the address is geocoded, and save.php checks again
			if (!geocoded_position) return true;
			var distance = L.latLng(geocoded_position.latitude, geocoded_position.longitude).distanceTo([latitude, longitude]);
			//a metre to spare for rounding, the same as save.php
			return distance <= max_distance + 1;
		}

		//the nearest position within the limit, so a dragged pin stops at the edge of the circle
		function limitPinPosition(position) {
			if (!geocoded_position) return position;
			var center = L.latLng(geocoded_position.latitude, geocoded_position.longitude);
			var distance = center.distanceTo(position);
			if (distance <= max_distance) return position;
			var scale = max_distance / distance;
			return L.latLng(center.lat + (position.lat - center.lat) * scale, center.lng + (position.lng - center.lng) * scale);
		}

		//the pin can only be dragged while it is being placed manually, and only as far as the circle
		function updatePinDragging() {
			if (limit_circle) {
				limit_circle.remove();
				limit_circle = null;
			}
			var marker = getMapMarkers()[0];
			if (!marker || !marker.dragging) return;
			if (!$fields.use_custom_coordinates.prop('checked')) {
				marker.dragging.disable();
				return;
			}
			if (geocoded_position) {
				limit_circle = L.circle([geocoded_position.latitude, geocoded_position.longitude], {
					radius: max_distance,
					color: '#2271b1',
					weight: 2,
					dashArray: '4 4',
					fillOpacity: 0.08,
					interactive: false
				}).addTo(getMap());
			}
			marker.dragging.enable();
			marker.off('drag').on('drag', function () {
				var position = marker.getLatLng();
				var limited = limitPinPosition(position);
				if (limited !== position) marker.setLatLng(limited);
			});
			marker.off('dragend').on('dragend', function () {
				var position = marker.getLatLng();
				//7 decimal places is about 1cm, plenty for a map pin
				pin_position = {latitude: +position.lat.toFixed(7), longitude: +position.lng.toFixed(7)};
				$fields.latitude.val(pin_position.latitude);
				$fields.longitude.val(pin_position.longitude);
				$fields.custom_coordinates.val(pin_position.latitude + ', ' + pin_position.longitude).clearState();
			});
		}

		//tick or untick manual pin placement, showing the coordinates field to match
		function setUseCustomCoordinates(custom) {
			$fields.use_custom_coordinates.prop('checked', custom);
			$('.meta_form_row.custom_coordinates').toggleClass('hidden', !custom);
			if (!custom) $fields.custom_coordinates.clearState();
			updatePinDragging();
		}

		$fields.use_custom_coordinates.on('change', function () {
			var custom = $(this).prop('checked');
			setUseCustomCoordinates(custom);
			if (!custom && geocoded_position) {
				//back to where the address puts it
				setPin(geocoded_position.latitude, geocoded_position.longitude);
			}
		});

		//pasted or typed coordinates, eg -34.0652985, 18.8359404
		$fields.custom_coordinates
			.on('change', function () {
				var match = $(this).val().trim().match(/^(-?\d+(?:\.\d+)?)\s*[,\s]\s*(-?\d+(?:\.\d+)?)$/);
				var latitude = match ? parseFloat(match[1]) : NaN;
				var longitude = match ? parseFloat(match[2]) : NaN;
				if (!(Math.abs(latitude) <= 90 && Math.abs(longitude) <= 180)) {
					$fields.custom_coordinates.setState('error', 1);
					return;
				}
				//too far away: leave the pin where it is
				if (!pinWithinLimit(latitude, longitude)) {
					$fields.custom_coordinates.setState('error', 2);
					return;
				}
				setPin(latitude, longitude);
			})
			.on('keydown', function (e) {
				//enter would submit the whole post form
				if (e.key === 'Enter') {
					e.preventDefault();
					$(this).trigger('change');
				}
			});

		//address / map
		$fields.formatted_address
			.on('change', function () {
				//disable submit until geocoding completes
				$fields.formatted_address.setState('loading');

				//setting new form
				$fields.latitude.val('');
				$fields.longitude.val('');

				var val = $(this).val().trim();

				if (!val.length) {
					createMap(false);
					$fields.formatted_address.val(''); //clear any spaces
                    if ($fields.in_person.filter('[value="yes"]').prop('checked')) {
                        // inperson gets error 1, specific address
                        $fields.formatted_address.setState('error', 1);
                    } else {
                        // online gets error 3, general / approximate address
                        $fields.formatted_address.setState('error', 3);
                    }
					return;
				}

				$.getJSON(
					tsml.ajaxurl,
					{
						action: 'tsml_geocode',
						address: val,
						nonce: tsml.nonce
					},
					function (geocoded) {
						console.log('Geocoded: ', geocoded);
						//check status first, eg REQUEST_DENIED, ZERO_RESULTS
						if (geocoded.status == 'error') {
                            $fields.formatted_address.setState('error', 2);
                            return;
                        }

						//manual pins are only for specific addresses
						var approximate = geocoded.approximate === 'yes';
						$('.meta_form_row.use_custom_coordinates').toggleClass('hidden', approximate);
						if (approximate) setUseCustomCoordinates(false);

						//set lat + lng, keeping a manually placed pin while the address stays the same
						var same_address = geocoded.formatted_address === resolved_address;
						resolved_address = geocoded.formatted_address;
						geocoded_position = {latitude: geocoded.latitude, longitude: geocoded.longitude};
						if (same_address && $fields.use_custom_coordinates.prop('checked')) {
							setPin(pin_position.latitude, pin_position.longitude);
						} else {
							setPin(geocoded.latitude, geocoded.longitude, geocoded.approximate);
						}

						//guess region if not set
						var region_id = false;
						if (!$('select#region option[selected]').length) {
							$('select#region option').each(function () {
								var region_name = $(this).text().replace('&nbsp;', '').trim();
								if (geocoded.city && region_name == geocoded.city) {
									region_id = $(this).attr('value');
								} else if (geocoded.formatted_address.indexOf(region_name) != -1) {
									region_id = $(this).attr('value');
								}
							});
						}

						//save address and check apply change box status
						$fields.formatted_address.val(geocoded.formatted_address).trigger('keyup');

						$fields.approximate.val(geocoded.approximate);

						//check if location with same address is already in the system, populate form
						$.getJSON(
							tsml.ajaxurl,
							{
								action: 'tsml_address',
								formatted_address: geocoded.formatted_address
							},
							function (data) {
								if (data) {
									$fields.location.val(data.location);
									if (data.region != $fields.region.val()) {
										$('select[name=region] option').prop('selected', false);
										$('select[name=region] option[value=' + data.region + ']').prop('selected', true);
									}
									$fields.location_notes.val(data.location_notes);
								}

								//a newly entered address uses its location's manually placed pin, if it has one
								if (!same_address && !approximate) {
									if (data && data.use_custom_coordinates === 'yes') {
										setUseCustomCoordinates(true);
										setPin(data.latitude, data.longitude);
									} else {
										setUseCustomCoordinates(false);
									}
								}

								if ((!data || !data.region) && !$('select#region option[selected]').length && region_id) {
									//set to guessed region earlier
									$('select[name=region] option[value=' + region_id + ']').prop('selected', true);
								}

								// hide error/warning messages
								resetClasses();

								meeting_is_online = $fields.conference_url.val() != '' || $fields.conference_phone.val() != '';
								// In-person meetings can't have approximate addresses
								if ($('input[name=in_person]:checked').val() == 'yes' && $fields.approximate.val() == 'yes') {
									$fields.formatted_address.setState('error', 1);
								} else if ($('input[name=in_person]:checked').val() == 'no' && $fields.approximate.val() == 'no' && meeting_is_online) {
                                    $fields.formatted_address.setState('warning', 4);
								} else {
									//field is good
									$fields.formatted_address.clearState();
								}
							}
						);
					}
				);
			})
			.on('keyup', function () {
				//disable submit, will need to do geocoding on change
				var original_address = $(this).attr('data-original-value');
				if (original_address != $(this).val()) {
					$fields.formatted_address.setState('loading');
				}

				//unhide apply address to location?
				if ($('div.apply_address_to_location').length) {
					if (original_address.length && original_address != $(this).val()) {
						$('div.apply_address_to_location').removeClass('hidden');
					} else {
						$('div.apply_address_to_location').addClass('hidden');
					}
				}
			});

		// Verify address when a change to in_person question
		$fields.in_person.on('change', function () {
			$fields.formatted_address.trigger('change');
		});

		// Conference URL validation
		$fields.conference_url.validate = function() {
			$fields.conference_url.clearState();
			var conferenceUrl = decodeURI($fields.conference_url.val());
			// if is zoom...
			if (conferenceUrl.match(/\bzoom\.us\b/i)) {
				// format 1: https://zoom.us/j/1234567890
				// but doesn't include meeting number, error
				let zoomFormat1 = conferenceUrl.match(/^(https?:\/\/)*([a-z0-9]+\.)*zoom\.us\/j\/(\d{8,20})(.*)$/i);
				// format 2: https://us02web.zoom.us/meeting/register/abcdef123456_ABCDEF1234r#/registration
				let zoomFormat2 = conferenceUrl.match(/^(https?:\/\/)*([a-z0-9]+\.)*zoom\.us\/meeting\/register\/[a-z0-9\_]{10,}.*/i)
				if (zoomFormat1 || zoomFormat2) {
					// trim subdomains, which may indicate owning organizations
					let newConferenceUrl = conferenceUrl.replace(/^(https?:\/\/)*([a-z0-9]+\.)*zoom\.us/, 'https://zoom.us');
					if (newConferenceUrl !== conferenceUrl) {
						$fields.conference_url.val(newConferenceUrl);
						$fields.conference_url.setState('warning', 2);
					}
				} else {
					$fields.conference_url.setState('error', 1);
					return;
				}
			}
		};

		// [20250426] Temporarily allow conference url check with $tsml_debug
		// validate conference url on change and once on initial load
		if (tsml.tsml_debug) {
			$fields.conference_url.on('change', $fields.conference_url.validate);
			$fields.conference_url.validate();
		}

		$fields.conference_phone.on('change', function () {
			$fields.formatted_address.trigger('change');
		});

        // validate group id
        $fields.external_group_id.validate = function() {
            var value = $fields.external_group_id.val().trim();
            // for AA must be a Fellowship Connection number, other programs can use anything
            if (value && $fields.external_group_id.data('program') === 'aa' && !value.match(/^[0-9]{9}$/)) {
                $fields.external_group_id.setState('error', 1);
            } else {
                $fields.external_group_id.clearState();
            }
        }
        // for AA only allow digits. extra ones aren't cut off, because that could turn a typo into another group's number
        $fields.external_group_id.filter('[data-program=aa]').on('input', function() {
            var digits = this.value.replace(/[^0-9]/g, '');
            if (digits !== this.value) {
                // keep the cursor where it was
                var position = this.value.slice(0, this.selectionStart).replace(/[^0-9]/g, '').length;
                this.value = digits;
                this.setSelectionRange(position, position);
            }
        });
        $fields.external_group_id.on('change', $fields.external_group_id.validate);
        $fields.external_group_id.validate();

        // validate paypal name
        $fields.paypal.validate = function() {
            var value = $fields.paypal.val().trim();
            // must be letters and numbers, under 20 characters
            // reference: https://www.paypal.com/us/cshelp/article/what-is-paypalme-help432
            if (value && !value.match(/^[a-z0-9]{1,20}$/i)) {
                $fields.paypal.setState('error', 1);
            } else {
                $fields.paypal.clearState();
            }
        }
        $fields.paypal.on('change', $fields.paypal.validate);
        $fields.paypal.validate();

        // validate homegroup_online name
        $fields.homegroup_online.validate = function() {
            var value = $fields.homegroup_online.val().trim();
            // must be letters and numbers
            if (value && !value.match(/^[a-zA-Z0-9_-]*$/i)) {
                $fields.homegroup_online.setState('error', 1);
            } else {
                $fields.homegroup_online.clearState();
            }
        }
        $fields.homegroup_online.on('change', $fields.homegroup_online.validate);
        $fields.homegroup_online.validate();

		//after first save, check address on load
        if (!$('#auto_draft').val()) {
		    $fields.formatted_address.trigger('change');
        }
	}
});
