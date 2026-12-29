=== 12 Step Meeting List ===
Contributors: code4recovery
Donate link: https://code4recovery.org/contribute
Requires at least: 6.3
Requires PHP: 7.2
Tested up to: 7.2
Stable tag: 3.19.24
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

This plugin helps twelve step recovery programs list their meetings. It standardizes addresses, and displays results in a searchable list and map.

== Description ==

This plugin helps twelve step recovery programs list their meetings. It standardizes addresses, and displays results in a searchable list and map.

It's also the easiest way for Alcoholics Anonymous service entities to get listed in the [Meeting Guide mobile app](https://www.aa.org/meeting-guide-app/) for iOS and Android devices.

This plugin was originally designed to maintain a list of A.A. meetings in Santa Clara County, CA. It is now used to provide meeting information for A.A. and other 12-step recovery groups around the world.

= Notes =

* The Meeting Notes field is for any non-standardized meeting info, such as Basement, or Building C
* Location should be a simple place-name, eg Queen of the Valley Hospital
* Address should only be the address; no "Upstairs" or "Building C" or "Near 2nd Ave"
* You can fill in a very basic address and then when you tab away from that field you will see it try to standardize the address for you. If you write "1000 trancas, napa" it will replace it with "1000 Trancas St, Napa, CA 94558, USA."

== Installation ==

Just install the plugin and start entering your meetings. That is all it takes to get started!

== Frequently Asked Questions ==

= My meeting type isn't listed! =
If it's a broadly-applicable meeting type, please ask us in the [discussions forum](https://github.com/code4recovery/12-step-meeting-list/discussions). We must maintain consistency for the [mobile apps](https://www.aa.org/meeting-guide-app/), so not all proposals are accepted.

If you have access to your theme's functions.php, you may add additional meeting types or rename existing ones. Simply adapt the following example to your purposes:

	if (function_exists('tsml_custom_types')) {
		tsml_custom_types(array(
			'XYZ' => 'My Custom Type',
		));
	}

Please note a few things about custom types:

1. Once you've added the type, you will see it under 'More' on the Meeting edit screen. It will show up in the dropdown once you use it on a meeting.
1. Be careful with the codes ("XYZ" in the above example) as this gives you the ability to replace existing types.
1. Note that custom meeting types are not imported into the Meeting Guide app.
1. They are for members in recovery to find a meeting. If you can't imagine an addict looking for a meeting this way, then we recommend not adding it to your site.
1. Don't add a type for the default, eg 'Non-Smoking.' If you do that, then you have to be vigilant about tagging every last meeting in order to make the data complete.

= Where are my meetings listed? =
It depends on your Permalinks setup. The easiest way to find the link is to go to the **Dashboard > Meetings > Import & Export** page and look for it under "Where's My Info?"

= I need to correct a meeting address or change a pin's location =
We get our geocoding positions from Google. Google is correct an amazing amount of the time, but not always.

To move a pin, edit any meeting at that address and tick **Adjust the map pin manually** under the map. You can then drag the pin, or paste coordinates (latitude, longitude) into the **Coordinates** field. The pin applies to all meetings at that address, and is kept when the address is geocoded again. Other sites running 12 Step Meeting List that import your meeting feed will use your pin too.

The pin can be moved up to 100 m (330 ft) from where the address puts it. A site importing your feed checks your pin against its own limit, and uses the geocoded position if your pin is further away. To change the limit on your site, add this to your theme's functions.php, with the distance in metres.

	$tsml_custom_coordinates_max_distance_meters = 200;

If you need to correct the address itself, or prefer to manage locations in code, add this to your theme's functions.php.

Note you can add multiple entries to the array below.

	if (function_exists('tsml_custom_addresses')) {
		tsml_custom_addresses(array(
			'5 Avenue Anatole France, 75007 Paris, France' => array(
				'formatted_address' => '5 Avenue Anatole France, 75007 Paris, France',
				'city' => 'Paris',
				'latitude' => 48.858372,
				'longitude' => 2.294481,
				'approximate' => 'no',
			),
		));
	}

= Can I update the type descriptions? = 

Yes, you can add, update, or remove these descriptions. Adapt this example as needed and add it to your theme's functions.php. Using an empty string `''` will unset the type.

	if (function_exists('tsml_custom_descriptions')) {
		tsml_custom_descriptions([
			'C' => 'Special closed type description',
			'O' => '', //this type has been removed
		]);
	}

= Can I customize the map appearance? =
You can customize the map tiles by adding code like this to your theme's functions.php. (In this example, you'd need to get a Mapbox API key at Mapbox.com. More providers are here: https://leaflet-extras.github.io/leaflet-providers/preview/)

	$tsml_map = [
		'tiles' => [
			'url' => 'https://api.mapbox.com/styles/v1/mapbox/streets-v11/tiles/{z}/{x}/{y}?access_token=pk.your.mapbox.api.key',
			'attribution' => 'Map data &copy; <a href="https://www.openstreetmap.org/">OpenStreetMap</a>, Imagery © <a href="https://www.mapbox.com/">Mapbox</a>',
		]
	];	


= How can I make the Region dropdown not be collapsible? =
Add this CSS to your theme:

	div#tsml #meetings .controls ul.dropdown-menu div.expand { display: none; }
	div#tsml #meetings .controls ul.dropdown-menu ul.children { height: auto; }

= How can I show Any Day by default? =
The easiest way is to link to that view straight from your navigation. Usually that looks like `/meetings/?tsml-day=any`, but it can vary depending on your settings.

If you'd prefer to keep the default address, you could add this code to your theme's functions.php instead:

	$tsml_defaults['day'] = null;

= How do I change the default search radius for location searches? =
Add this to your theme's functions.php. The value should be an existing value, ie 1, 5, 10, 25 or 50.

	$tsml_defaults['distance'] = 25;

= Can I get the meeting list to display the full address, including city, state and country? =
Add this to your theme's functions.php.

	$tsml_street_only = false;

= Can I set a custom "Update Meeting Info" button in TSML UI? =
Add a URL to your theme's functions.php.

	$tsml_feedback_url = '/feedback';

You can add variables to the URL that can be picked up by a form plugin:

	$tsml_feedback_url = '/feedback?slug={{slug}}&id={{id}}&name={{name}}&day={{day}}&time={{time}}&end_time={{end_time}}&types={{types}}&notes={{notes}}&conference_url={{conference_url}}&conference_url_notes={{conference_url_notes}}&conference_phone={{conference_phone}}&conference_phone_notes={{conference_phone_notes}}&location={{location}}&formatted_address={{formatted_address}}&region={{region}}&location_notes={{location_notes}}&group={{group}}&group_notes={{group_notes}}&district={{district}}&website={{website}}&email={{email}}&phone={{phone}}&venmo={{venmo}}&square={{square}}&paypal={{paypal}}&data_source_name={{data_source_name}}';

Feel free to adjust as necessary. This can also be a new email URL, such as:

	$tsml_feedback_url = "mailto:office@domain.com?subject={{slug}}";

= Can I change the order of the columns on the meeting list page, eg put the Region first? =
Add this to your theme's functions.php. Feel free to change the order or column names (eg 'Region') but keep the keys the same (eg 'region').

	$tsml_columns = array(
		'region' => 'Region',
		'time' => 'Time',
		'distance' => 'Distance',
		'name' => 'Name',
		'location_group' => 'Location / Group',
		'address' => 'Address',
		'types' => 'Types'
	);

= Can I change the "Location / Group" column to display only the Location name instead?
Add this to your theme's functions.php.

	$tsml_columns = array(
		'region' => 'Region',
		'time' => 'Time',
		'distance' => 'Distance',
		'name' => 'Name',
		'location' => 'Location',
		'address' => 'Address',
		'types' => 'Types'
	);

= Can I change the default sort order on the meeting list page? =
By default, the plugin sorts by day, then time, then location name. To set your own sort index, add this to your functions.php:

	$tsml_sort_by = 'region'; //options are name, location, address, time, or region

= How can I override the meeting list or detail pages? =
If you are using the "Legacy UI" appearance, copy the files from the plugin's templates directory into your theme's root directory. If you're using a theme from the Theme Directory, you may be better off creating a [Child Theme](https://codex.wordpress.org/Child_Themes). Now, you may override those pages. The archive-meetings.php file controls the meeting list page, single-meetings.php controls the meetings detail, and single-locations.php controls the location detail.

If you are using TSML UI, then adding local CSS is the best way to customize the appearance of the meeting finder.

*Please note* these pages will evolve over time. If you override, you will someday experience website errors after an update. If that happens, please update your theme's copy of the plugin pages.

= Can I see types in the meeting list? And can I adjust the /Men and /Women after the meeting name? =
To see types in the meeting list, one way to do it is to add some CSS to your theme which will make a types column visible.

	@media screen and (min-width: 768px) {
		div#tsml #meetings .types { display: table-cell !important; }
	}

One drawback of this approach is that it shows all the meeting types, and you might not want all of them to be displayed over and over in the meeting list.

Another approach is to adjust which meeting types are "flagged" in the meeting names, by default for most programs this is /Men and /Women. To adjust this, find the meeting type code for each type you want to show and include it in your theme's functions.php like this:

	if (function_exists('tsml_custom_flags')) {
		tsml_custom_flags(array('M', 'W', 'O', 'C'));
	}

The code above will add "Open" and "Closed" flags to the meeting name.

= Can I import a custom spreadsheet format? =
If you don't mind some PHP programming, then yes! Create a function called `tsml_import_reformat`, and use it to
reformat your incoming data to the standard format

	if (!function_exists('tsml_import_reformat')) {
		function tsml_import_reformat($meetings) {
			//your code goes here
			return $meetings;
		}
	}

= How can I change some of the text on the template pages, eg the column headings? =
You can make use of the [gettext filter](https://codex.wordpress.org/Plugin_API/Filter_Reference/gettext) to override the plugin's translation strings. For example, if you wanted to replace 'Region' with 'City,' you could add the following to your functions.php file.

	function theme_override_tsml_strings($translated_text, $text, $domain) {
		if ($domain == '12-step-meeting-list') {
			switch ($translated_text) {
				case 'Region':
					return 'City';
			}
		}
		return $translated_text;
	}
	add_filter('gettext', 'theme_override_tsml_strings', 20, 3);

= How can I temporarily hide a meeting without deleting it? =
Save it as a draft by editing the meeting's Status.

= Are there shortcodes? =
Yes, you can use `[tsml_meeting_count]`, `[tsml_location_count]`, `[tsml_group_count]`, and `[tsml_region_count]` to display human-formatted counts of your entities. For example, "Our area currently comprises [tsml_meeting_count] meetings." 

`[tsml_next_meetings count="5"]` displays a small table with the next several meetings in it. Use the `count` parameter to adjust how many are displayed. This will be unstyled if you're not using bootstrap in your theme.

Use `[tsml_types_list]` and `[tsml_regions_list]` to output linked lists to your meeting finder.

Use `[tsml_ui]` to display the TSML UI meeting finder. Optionally you may pass parameters, for example: `[tsml_ui weekday="sunday" type="women,closed"]`

= Are there translations to other languages? =
It is translated into Polish. If you would like to volunteer to help translate another language, we would be pleased to work with you.

= I entered contact information into the meeting edit page but don't see it displayed on the site. =
That's right, we don't display that information by default for the sake of anonymity. To display it in your theme, go to Meetings > Settings and set the Meeting/Group Contacts dropdown to "public."

= Can I run this as my main website homepage? =
Sure. Try adding this code to your theme's functions.php:

	add_action('pre_get_posts', 'tsml_front_page');

Also check out our [One Page Meeting List](https://github.com/code4recovery/one-page-meeting-list) theme.

= Can I use this plugin to list telephone meetings or other meetings without a fixed location? =
Yes, but you will need to enter an approximate location. To do this simply enter the city and state or province of the general geographic location of the meeting into the address field.

= Can I change the URL of the meetings list? =
Yes, try setting the $tsml_slug variable in your functions.php.

	$tsml_slug = 'schedule';

You may set it to false to hide the public meeting finder altogether.

To apply these changes, you must go to Settings > Permalinks and click "Save Changes"

= Can I update the $tsml_slug to be appended after the site url instead of the blog url identified in permalinks structure
Yes, you can use the following filter to change the with_front configuration from true to false

	add_filter( 'tsml_meeting_with_front', '__return_false');

= Can I use my own geocoding API key?
Yes, add the following to your theme's functions.php. Make sure you've enabled the Geocoding API in the Google Cloud Console.

	$tsml_google_geocoding_key = 'my.api.key.goes.here';

= How can I report security bugs?

To report a security issue, please use the [Security Tab](https://github.com/code4recovery/12-step-meeting-list/security) on our GitHub repo, 
located under the repository name. If you cannot see the "Security" tab, select the ... dropdown menu, and then click Security. 
Please include as much information as possible, including steps to help our team recreate the issue.

= Can I include custom fields in the CSV export?

Yes, you will need to know the key name of the field. Then include an array in your theme's function.php file:

	$tsml_custom_meeting_fields = [
		'my_custom_field_key' => 'My Custom Field',
	];



== Screenshots ==

1. Meeting list page
1. Meeting map
1. Meeting detail page
1. Edit meeting
1. Edit location

== Changelog ==

= 3.19.24 =
* Add an optional Group ID to groups, expected to be the Fellowship Connection number for A.A., and include `program` and `group_id` in the meetings feed. The feed's `group_id` used to be an internal WordPress ID [more info](https://github.com/code4recovery/12-step-meeting-list/pull/2081)
* For custom templates: to get a group's meetings, use `tsml_get_group_meetings($meeting->group_id)` instead of `tsml_get_meetings(['group_id' => $meeting->group_id])`, which now expects the new Group ID [more info](https://github.com/code4recovery/12-step-meeting-list/pull/2081)
* Hide regions and districts from the legacy meeting list when their last meeting is deleted, and regions when it's trashed or unpublished [more info](https://github.com/code4recovery/12-step-meeting-list/pull/2085)
* Require WordPress 6.3 or later [more info](https://github.com/code4recovery/12-step-meeting-list/pull/2085)
* Keep manually placed map pins when importing another site's feed, if they're within the importing site's distance limit [more info](https://github.com/code4recovery/12-step-meeting-list/pull/2031)
* Stop sending the `[tsml_ui]` shortcode's `language` to TSML UI as a default filter; it still sets the interface language [more info](https://github.com/code4recovery/12-step-meeting-list/pull/2087)

= 3.19.23 =
* Security: improve validation of meeting and group data [more info](https://github.com/code4recovery/12-step-meeting-list/pull/2082)

= 3.19.22 =
* Security: limit Import & Export to editors and administrators, and require permission to manage regions to delete on import [more info](https://github.com/code4recovery/12-step-meeting-list/pull/2073)
* Speed up CSV imports, and show an error with a Resume button if an import stops [more info](https://github.com/code4recovery/12-step-meeting-list/pull/2070)
* Add French translation [more info](https://github.com/code4recovery/12-step-meeting-list/pull/1972)
* Add German, Spanish, Japanese, Dutch, Brazilian Portuguese, Slovak, Swedish and Thai translations, and fall back to a translation in the same language for regional locales [more info](https://github.com/code4recovery/12-step-meeting-list/pull/2071)
* Show meeting counts on the Regions admin page [more info](https://github.com/code4recovery/12-step-meeting-list/pull/2068)
* Hide the Regions and Districts menus from users who can't manage them, such as Authors [more info](https://github.com/code4recovery/12-step-meeting-list/pull/2074)

= 3.19.21 =
* Rebuild the meetings cache when a region is edited or deleted [more info](https://github.com/code4recovery/12-step-meeting-list/pull/2052)
* Sanitize meeting block CSS before rendering [more info](https://github.com/code4recovery/12-step-meeting-list/pull/2042)
* Stop defaulting the public entity email to the site admin's address [more info](https://github.com/code4recovery/12-step-meeting-list/pull/2053)
* Add Latvian translation [more info](https://github.com/code4recovery/12-step-meeting-list/pull/2065)
* Tested with WordPress 7.2 [more info](https://github.com/code4recovery/12-step-meeting-list/pull/2056)
* Upgrade dependencies

= 3.19.20 =
* Improve SEO by tweaking JSON schema [more info](https://github.com/code4recovery/12-step-meeting-list/pull/2028)
* Retire change detection [more info](https://github.com/code4recovery/12-step-meeting-list/pull/2034)
* Allow map pin to be moved [more info](https://github.com/code4recovery/12-step-meeting-list/pull/2026)
* Fix PHP deprecation notices when uploading a CSV [more info](https://github.com/code4recovery/12-step-meeting-list/pull/2032)
* Developer updates [more info](https://github.com/code4recovery/12-step-meeting-list/pull/2019) and [more info](https://github.com/code4recovery/12-step-meeting-list/pull/2015)
* Upgrade dependencies

= 3.19.19 =
* Declare `variables.php` globals so WP-CLI and cron imports don't fatal on PHP 8+ [more info](https://github.com/code4recovery/12-step-meeting-list/pull/2013)

= 3.19.18 =
* Switch default map tiles from Carto to OpenStreetMap, as Carto now requires an API key [more info](https://github.com/code4recovery/12-step-meeting-list/pull/1994)
* Don't let an unreachable data source block the auto-import queue [more info](https://github.com/code4recovery/12-step-meeting-list/pull/1990)

= 3.19.17 =
* Sanitize event log for security [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1979)
* Recognize Cloudflare security challenges when importing [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1978)
* Upgrade dependencies

= 3.19.16 =
* Upgrade dependencies

= 3.19.15 =
* Use custom map tiles [more info](https://github.com/code4recovery/12-step-meeting-list/discussions/1941)

= 3.19.14 =
* Maps were not rendering on the Legacy UI main meetings page [more info](https://github.com/code4recovery/12-step-meeting-list/discussions/1941)
* When linking to the Legacy UI meetings page with map view selected, the list view was shown

= 3.19.13 =
* WordPress 7.0 testing
* Upgrade dependencies

= 3.19.12 =
* Enable language setting in `[tsml_ui]` shortcode [more info](https://github.com/code4recovery/12-step-meeting-list/discussions/1846#discussioncomment-16610243)
* Upgrade dependencies [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1910)

= 3.19.11 =
* Clean up global variables for importing [more info](https://github.com/code4recovery/12-step-meeting-list/discussions/1895)
* Fix distance filter when KM selected [more info](https://github.com/code4recovery/12-step-meeting-list/discussions/1897)

= 3.19.10 =
* Updated "Square Cash" field label to "Cash App" [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1857)
* Fix PHP warning [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1869)
* Expanding use of Timezone picker, adding most-used at top of list [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1774)
* Close security vulnerabilities [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1886) and [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1887)

= 3.19.9 =
* Add additional SLAA meeting types [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1829)

= 3.19.8 =
* Improve handling custom types in TSML UI [more info](https://github.com/code4recovery/12-step-meeting-list/discussions/1793)

= 3.19.7 =
* Don't append unrecognized types to notes when importing [more info](https://github.com/code4recovery/12-step-meeting-list/discussions/1812)
* Improvement to distance settings (was appending &distance= to permalinks in some cases)

= 3.19.6 =
* Add Sign Language type for Al-Anon [more info](https://github.com/code4recovery/12-step-meeting-list/discussions/1807)

= 3.19.5 =
* Allow removing a type using tsml_custom_types [more info](https://github.com/code4recovery/12-step-meeting-list/discussions/1802)
* Fix distance setting in TSML UI shortcode

= 3.19.4 =
* Fix TSML UI path param when inside a subdirectory [more info](https://github.com/code4recovery/12-step-meeting-list/discussions/1781)
* Fix translation warning [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1784)

= 3.19.3 =
* Fix TSML UI rendering [more info](https://github.com/code4recovery/12-step-meeting-list/discussions/1781)

= 3.19.2 =
* Fix shortcode issue [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1776)

= 3.19.1 =
* Sync types with spec [more info](https://github.com/code4recovery/12-step-meeting-list/issues/924)
* Fix issues when `$tsml_slug` is empty
* Add support for TSML UI "pretty permalinks" [more info](https://github.com/code4recovery/tsml-ui/pull/475)

= 3.19 =
* Replace Google/Mapbox with OSM/Leaflet [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1740)
* Fix distance filters not persisting after reload [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1753)

= 3.18.5 =
* Switch geocoding service [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1744)
* Fix error with corrupted cache [more info](https://github.com/code4recovery/12-step-meeting-list/discussions/1746)

= 3.18.4 =
* Patching vulnerability finding in tsml shortcode
* Fix 11th Step Meditation always being checked [more info](https://github.com/code4recovery/12-step-meeting-list/discussions/1728)
* Add conference URL information to meeting change emails [more info](https://github.com/code4recovery/12-step-meeting-list/issues/802)
* Don't send meeting change notification if the meeting isn't published yet [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1325)

= 3.18.3 =
* Adding unversioned file

= 3.18.2 =
* Adding alternate wp-json path for meeting feed

= 3.18.1 =
* Add startDate property to JSON-LD schema

= 3.18 =
* Hidden page to improve SEO for Legacy UI and TSML UI [more info](https://github.com/code4recovery/12-step-meeting-list/discussions/1721)

= 3.17.1 =
* Fix online meeting issue for Support Groups [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1716)

= 3.17 =
* Automated import refreshing [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1286)
* Add Marijuana Anonymous [more info](https://github.com/code4recovery/12-step-meeting-list/pull/1703)
* Fix Eating Disorders Anonymous types [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1673)
* Fix 'view more' button in Upcoming Meetings Widget when using TSML UI [more info](https://github.com/code4recovery/12-step-meeting-list/pull/1690)
* Fix search typeahead in Legacy UI [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1706)

= 3.16.18 =
* Temporarily stop requiring Zoom IDs in conference URLs [more info](https://github.com/code4recovery/12-step-meeting-list/discussions/1665)

= 3.16.17 =
* Add standardized list of languages for all programs with backward compatibility [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1252)
* Add page level error messages on edit meeting form [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1594)
* Add data source labels [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1580)

= 3.16.16 =
* Add types for ACA [more info](https://github.com/code4recovery/12-step-meeting-list/discussions/1650)
* Fix Legacy UI search bookmarking [more info](https://github.com/code4recovery/12-step-meeting-list/discussions/1655)
* Bump dependencies

= 3.16.15 =
* Add Finnish [more info](https://github.com/code4recovery/central/issues/31)
* Add Homegroup Online [more info](https://github.com/code4recovery/spec/pull/111)

= 3.16.14 =
* Fix sorting by distance in Legacy UI [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1619)
* Updated meeting import comparison to bulk query meetings / run quicker [more info](https://github.com/code4recovery/12-step-meeting-list/discussions/1629)

= 3.16.13 =
* Fix issue saving online-only meetings with specific addresses [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1614)

= 3.16.12 =
* New meetings block [more info](https://github.com/code4recovery/12-step-meeting-list/pull/1383)
* Fix custom type descriptions and flags [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1606)
* Fix "near location" distance bug in legacy UI [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1611)

= 3.16.11 =
* Fix meetings with apostrophe values always showing up as changed [more info](https://github.com/code4recovery/12-step-meeting-list/discussions/1599)

= 3.16.10 =
* Fix syntax error on PHP 7.2 [more info](https://github.com/code4recovery/12-step-meeting-list/discussions/1598)

= 3.16.9 =
* Fix custom types [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1595)
* Fix address not displaying on meeting detail [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1597)
* Fix line breaks not showing up on meeting and location notes

= 3.16.8 =
* Fix compatibility with 12 Step Meeting List Feedback Enhancement plugin [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1592)

= 3.16.7 =
* Fix issues with the region / district dropdown in Legacy UI [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1588)

= 3.16.6 =
* Handle security vulnerabilities reported by outside service [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1583)
# Fix issues reported with 3.16.5 (mainly HTML being output as text) [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1586)

= 3.16.5 =
* Fix PHP notice about translations [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1582)
* Refactors suggeted by the Plugin Check plugin [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1569)
* Confirm when removing a feed [more info](https://github.com/code4recovery/12-step-meeting-list/pull/1570)

= 3.16.4 =
* Add conference providers [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1564)

= 3.16.3 =
* Redirect legacy UI query parameters when using TSML UI [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1461)
* Import Google Sheets directly [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1348)
* Test with WordPress 6.7 [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1553)
* Fix counts on region admin screen [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1204)
* Filter for meeting types on admin page [more info](https://github.com/code4recovery/12-step-meeting-list/issues/370)
* Fix TSML UI widget layout on some themes [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1427)

= 3.16.2 =
* Fix bug when importing types from CSV [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1544)

= 3.16.1 =
* Improve sanitization of imported data [more info](https://github.com/code4recovery/12-step-meeting-list/discussions/1542)

= 3.16 =
* Add entity description fields to meeting listings [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1498)
* Add `async` property to TSML UI script tag to fix potential issue with next release [more info](https://github.com/code4recovery/tsml-ui/pull/423)

= 3.15.2 =
* Improve Zoom URL validation [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1500)
* Improve PayPal username validation [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1074)
* Allow `[tsml_ui]` shortcode to accept search and filter parameters [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1511)

= 3.15.1 =
* Reformat 'Change Detection Email' for better legibility. [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1497)
* Add "Proof of Attendance" type [more info](https://github.com/code4recovery/spec/issues/92)

= 3.15 =
* Modifies Import Data Source feature so that only the changes detected between an import feed and the local database are applied as updates. [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1075)

= 3.14.38 =
* Fixing more import errors [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1469)

= 3.14.37 =
* Fix import errors [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1469)

= 3.14.36 =
* Add Eating Disorders Anonymous [more info](https://github.com/code4recovery/12-step-meeting-list/pull/1447)
* Don't include custom fields in JSON feed [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1436)
* Update messaging about TSML UI supporting Mapbox only [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1453)
* Fix error when multibyte functions are not installed [more info](https://github.com/code4recovery/12-step-meeting-list/discussions/1443)

= 3.14.35 =
* Add timezone support [more info](https://github.com/code4recovery/12-step-meeting-list/issues/930)
* Import custom fields from CSV file [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1416)
* New tools to debug geocode cache [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1432)

= 3.14.34 =
* Fix PHP vulnerability [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1415)
* Fix PHP deprecation warning [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1399)
* Improve coverage of translatable strings [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1402)

= 3.14.33 =
* Fix PHP warning [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1366)
* Update "tested up to" value [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1390)

= 3.14.32 =
* Fix bug preventing removal of online meeting URLs [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1354)

= 3.14.31 =
* Improve page appearance with block themes [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1260)

= 3.14.30 =
* Add SECURITY.md [more info](https://github.com/code4recovery/12-step-meeting-list/pull/1332)
* Fix page appearance with block themes [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1260)
* Fix performance and appearance issues with search typeahead in Legacy appearance
* Fix minor issues on Region and District admin pages
* Fix minor issues when saving if debug mode is on and no region is selected
* Fix error when deleting plugin [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1342)

= 3.14.29 =
* Add ability to export custom field types [more info](https://github.com/code4recovery/12-step-meeting-list/discussions/1334)
* Limit CSV-downloading to editors and above

= 3.14.28 =
* Remove capability to make public CSV download links, since it looks like a security gap to researchers [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1329)

= 3.14.27 =
* Fix 404 on TSML UI data URL when using Flywheel [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1288)
* Prevent address and location fields from being translated by Google Translate [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1092)
* Fix warning in upcoming meetings widget when location name is empty [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1111)
* Fix permalink issues caused by deactivating, reactivating TSML [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1266)
* Fix PHP code warning [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1308)
* Include the name of the data source (if any) in the feedback URL
* Standardize whitespace format
* Fix NPM 401 issues
* Fix some potential edge-case security issues, and add notice about Patchstack [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1321)

= 3.14.26 =
* Fixes for wordpress.com [more info](https://github.com/code4recovery/12-step-meeting-list/discussions/1257) [also here](https://github.com/code4recovery/12-step-meeting-list/discussions/1273) [and here](https://github.com/code4recovery/12-step-meeting-list/discussions/1276)

= 3.14.25 =
* Security update

= 3.14.24 =
* Show error in TSML UI when time zone is not valid [more info](https://github.com/code4recovery/12-step-meeting-list/discussions/1241#discussioncomment-7408442)

= 3.14.23 =
* Fix compatibility with Advanced Custom Fields [more info](https://github.com/code4recovery/12-step-meeting-list/discussions/1239?converting=1#discussioncomment-7351769)

= 3.14.22 =
* Omit JSON regions array when empty [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1210)

= 3.14.21 =
* Fix map javascript errors [more info](https://github.com/code4recovery/12-step-meeting-list/discussions/1202)

= 3.14.20 =
* Add Survivors of Incest Anonymous [more info](https://github.com/code4recovery/12-step-meeting-list/discussions/1196)

= 3.14.19 =
* Bump 'tested with' WordPress version

= 3.14.18 =
* Fix settings page assets bug with WP 6.3 [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1185)

= 3.14.17 =
* Add Underearners Anonymous [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1169)
* Add TSML UI shortcode to FAQ [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1155)
* Export meeting author in CSV export [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1132)
* Legacy UI: display meeting phone and email within button labels on detail page [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1159)
* Legacy UI: expand keyword search to include region and district names [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1141)

= 3.14.16 =
* Fix issue where selecting a region and then using the bulk "move to trash" action emptied the public meetings page temporarily [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1049)

= 3.14.15 =
* Fix issue affecting some sites where a cron seems to be nuking permalinks [more](https://github.com/code4recovery/12-step-meeting-list/discussions/1126) [info](https://github.com/code4recovery/12-step-meeting-list/discussions/1130)

= 3.14.14 =
* Fix localization problems when site is in language other than English [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1106)
* Add new meeting type for NA [more info](https://github.com/code4recovery/12-step-meeting-list/pull/1124)

= 3.14.13 =
* `[tsml_types_list]` and `[tsml_regions_list]` shortcode links now work with TSML UI - [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1091)
* Editors can now use the Import & Export screen - [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1101)
* Fix possible PHP notice on upcoming meetings widget - [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1094)
* TSML now imports `12x12` meetings properly - [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1073)
* Helper function to set custom meeting type descriptions - [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1083)
* Remove legacy PDF code - [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1053)
* Add open source license (GPL2)

= 3.14.12 =
* District is now selected when joining a meeting to an existing group - [more info](https://github.com/code4recovery/12-step-meeting-list/issues/334)
* Fix for warning when refreshing a JSON feed - [more info](https://github.com/code4recovery/12-step-meeting-list/pull/1047)
* Provides info to help tech support / debugging - [more info](https://github.com/code4recovery/12-step-meeting-list/pull/1045)
* Add Dialpad as valid conference provider - [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1050)

= 3.14.11 =
* Fix missing file warning

= 3.14.10 =
* Split Import & Settings into separate pages - [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1028)
* Fix bugs when rendering Appointment meetings - [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1026)
* Add more options for linking TSML UI to a feedback URL - [more info](https://github.com/code4recovery/12-step-meeting-list/issues/849)
* Use TSML's geocoding key except when specified in code

= 3.14.9 =
* Fix bug in 3.14.8 causing Regions and Districts to not be editable - [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1016)
* Fix warning when type_descriptions are not set for program - [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1006)
* When using TSML UI, remove Online and Location Temporarily Closed as default flags - [more info](https://github.com/code4recovery/12-step-meeting-list/issues/1008)

= 3.14.8 =
* Remove deprecated "BETA" geocoding option
* Don't regenerate cache after every update
* Upgrade dev dependencies
* Overriding theme files no longer overrides TSML UI setting
* Add four new types for Al-Anon
* Remove automatic taxonomy pages
* Add ability for meetings page to be appended to site URL (rather than blog URL)
* Add Discord and GoTo.com as valid conference providers

= 3.14.7 =
* Fix directions button on mobile
* Fix TSML-UI data loading on GoDaddy CDN

= 3.14.6 =
* Add href link to meeting name for change detection
* Add flag settings to TSML UI configuration
* Fix build of directions URL for Google Maps

= 3.14.5 =
* Fix table layout bug when filtering
* Enable multiple levels of regions in TSML UI

= 3.14.4 =
* Set parent region on imported data source records
* Enable user-settable location-only column

= 3.14.3 =
* Add Jitsi conference provider
* Update Google Sheets importing to v4 API
* Expand change detection email report
* Add file timestamp to feed URL

= 3.14.2 =
* Rotating geocoding key to counter a spike in usage

= 3.14.1 =
* Make cache file unique

= 3.14 =
* Add Switch UI feature to facilitate switching between the two available user interface displays: Legacy UI and TSML UI
* Refactor Import & Settings page with tabs & cards to segregate and group features and settings
* Modify feed to follow the directive from setting "Meeting/Group Contacts Are" (Private/Public)
* Improve CSV export/import, includes contact and imported feed information
* Add TSML widget on WordPress dashboard

= 3.13 =
* Add change detection notification option for feeds
* Update url in TSML UI shortcode
* Fix district dropdown list
* Write approximate value when saving location

= 3.12.2 =
* Fix bug adding pages
* Fix database updates

= 3.12.1 =
* Add CSS class for past meetings
* Allow translations of attendance options
* Use a default meeting title if left blank
* Add CMA support
* Create feature_request.yml issue template

= 3.12 =
* Internal upgrades (please note: TSML, like WordPress, now requires PHP 5.6 or higher).
* Link to new PDF service.

= 3.11.3 =
* Address performance issues.
* Fix link to new Discussions (replaces Issues for public users).

= 3.11.2 =
* Fix widget filtering.
* Fix URL query parsing of `attendance_option`.
* Fix filtering options persistence.
* Revamp handling of online meeting links.
* Change open/closed definitions text.
* Fix display of online meeting location.
* Fix handling of `attendance_option` import.
* Update shortcode sytax for TSMLui.

= 3.11.1 =
* Fix PHP warnings.

= 3.11.0 =
* Add attendance option support, and improve online meeting support.
* Add support for custom MapBox themes.
* Improve TSMLui integration (short code, options).
* Fix bug preventing map from displaying.

= 3.10.0 =
* Add BETA feature for API Gateway to replace direct geocoding calls to Google.
* Add option for webmasters to configure their own Google geocoding API key.
* Fix bug related to display of 11th Step meeting type.
* Fix bug related to `tsml_addresses` ajax function.
* Improve cache entries.

= 3.9.6 =
* Hot-fix to replace API key and correct additional geocode-related bug.

= 3.9.5 =
* Hot-fix to remove geocode error when adding new meeting.

= 3.9.4 =
* Fix bugs associated with approximate values/display of directions dialogs.
* Fix bug preventing draft locations from showing in suggestions.
* Replace Twitter Typeahead with jQuery Autocomplete to fix dependency on
  deprecated jQuery code (should satisfy Wordpress 5.6 compatibility).

= 3.9.3 =
* Fix subversion process.

= 3.9.2 =
* Fix readme.txt version number.

= 3.9.1 =
* Hot fix.

= 3.9.0 =
* Added tracking of approximate location. Markers/Directions are not
  provided for approximate locations.
* Fixed bug leading to incorrect sorting in meetings list.
* Fixed broken link for support (Need Help?).
* Fixed bug preventing use of meeting cache.
* FAQ moved to Wiki on GitHub.

= 3.8.0 =
* Added notes fields for online/phone meetings.
* Fixed bug preventing selection of multiple types.
* Fixed bug preventing customized meeting URL.
* Fixed bug involving meetings in draft status stripping location.
* Fixed classname issue with online meeting provider.
* Added program type Compulsive Eaters Anonymous-HOW.
* Fixed JQuery error with Wordpress 5.5.

= 3.7.2 =
* Fixed bug involving end_time for meeting.

= 3.7.1 =
* Fixed bug introduced in previous version.

= 3.7.0 =
* Added additional support for 7th Tradition contributions.
* Added outdoor and seniors meeting types.
* Fixed bugs affecting contacts.
* Tweaked how contacts are displayed.

= 3.6.6 =
* Added TC and ONL flags for Al-Anon and other programs.

= 3.6.5 =
* Added hiding of conference phone numbers.
* Changed Temporary Closure to Location Temporary Closed.
* Changed online meeting to be accepted if dial-in only.
* Improved URL screening for csv/json imports.
* Improved front end styling for meetings.

= 3.6.4 =
* Updated CSV import/export and template to reflect added fields.
* Added abiility to bulk add/remove Temporary Closure type.
* Add two additional online conference types.
* Updated online phone button.
* Other bug fixes.

= 3.6.3 =
* Fixed issue with setting null for conference types.
* Fixed JSON feed not importing online conference info, and Venmo info.
* Added Skype conference type.

= 3.6.2 =
* Changes online meeting information from group to individual meeting (Issue #82).
* Adds front end styling for online meetings.

= 3.6.1 =
* Maintenance release

= 3.6.0 =
* Added feature to include online meeting information for temporarily closed meetings.
* Added "online meeting" type.

= 3.5.4 =
* Added temporary closure styling to widget.

= 3.5.3 =
* Changes to front end display supporting temporary closure tag.

= 3.5.2 =
* Adding "Temporary Closure" meeting type to all programs.

= 3.5.1 =
* Compatibility for PHP < 5.3
* "Need help" button on Import & Settings page

= 3.5.0 =
* Added option for upcoming meetings widget to display message if no further meetings exist for today.
* Added size to PDF generator.
* Fixed bug with restoring meetings from trash.
* Updated logo.

= 3.4.22 =
* Fixing bug in geocode caching (Ogden)

= 3.4.21 =
* Updating how PDF displays groups (hmbrecords)
* Updating documentation regarding JSON feeds (brianw)
* Updating bug and feature request processes

= 3.4.20 =
* Restoring PHP 5.3 compatibility

= 3.4.19 =
* Updating meeting types for Al-Anon

= 3.4.18 =
* Adding two new programs

= 3.4.17 =
* Importing Google Sheets (via Puget Sound)
* Fixing search with apostrophes (Houston)
* Further attempts to fix PDF errors (Ft Worth)

= 3.4.16 =
* Further attempts to fix PDF errors (Ft Worth)

= 3.4.15 =
* Fixing PDF error (Ft Worth)

= 3.4.14 =
* Geocode (Western MA, Traverse City)

= 3.4.13 =
* Hiding PHP notices for empty locations (Ft Worth)

= 3.4.12 =
* Fixing javascript bug when meeting has no types

= 3.4.11 =
* Fixing meeting types bug introduced in earlier commit

= 3.4.10 =
* Bugfixes relating to meeting type "flag" customization (Akron)

= 3.4.9 =
* PHP 5.2 compatibility (Hanover PA)

= 3.4.8 =
* Geocodes (Bolivia)

= 3.4.7 =
* Fixing night time filter

= 3.4.6 =
* Fixing error message in upcoming meetings widget (Inland Empire)
* Including slug in export CSV (Northern IL)
* Update cache when deleting meetings (Southern IL)
* Removing mention of non-AA programs from readme (San Diego)
* Fixing code formatting in FAQ

= 3.4.5 =
* Importing fix

= 3.4.4 =
* Syntax error on PHP < 5.4 (Palm Springs)
* FNV Import Location Field (Minnesota)
* District filtering working again

= 3.4.3 =
* Fixing filter for parent regions (PA Al Anon)
* Adding 'delete all' AJAX route
* Fixing JSON Import (San Francisco)

= 3.4.2 =
* Adding Non-Binary meeting type (Los Angeles)
* Geocodes (Western Mass)

= 3.4.1 =
* 3.4 was missing a file :(

= 3.4 =
* Major rewrite to make plugin more CPU-efficient (Ventura)
* Fixed bug where leaving a space at the end of a data source would cause an error
* Fixed bug where filters wouldn't work after switching to Google Map view (SCA)
* Added post_status to params for tsml_get_meetings() (New England SLAA)
* Some new geocode overrides
