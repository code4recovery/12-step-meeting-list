<?php

/**
 * Tests for the tsml_ui shortcode.
 */
class ShortcodesTest extends WP_UnitTestCase
{
    /**
     * Render the shortcode and return the config it passes to TSML UI.
     */
    private function config($shortcode)
    {
        wp_scripts()->remove('tsml_ui');
        do_shortcode($shortcode);
        $data = wp_scripts()->get_data('tsml_ui', 'data');
        $this->assertSame(1, preg_match('/var tsml_react_config = (.*);/', $data, $matches));
        return json_decode($matches[1], true);
    }

    public function test_language_is_not_a_default_filter()
    {
        $config = $this->config('[tsml_ui language="es" region="downtown"]');

        $this->assertSame('es', $config['language']);
        $this->assertArrayNotHasKey('language', $config['defaults']);
        $this->assertSame(['downtown'], $config['defaults']['region']);
    }

    public function test_language_is_empty_when_it_is_not_given()
    {
        $config = $this->config('[tsml_ui]');

        $this->assertSame('', $config['language']);
        $this->assertArrayNotHasKey('language', $config['defaults']);
    }
}
