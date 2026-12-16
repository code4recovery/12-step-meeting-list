<?php

/**
 * Tests for tsml_mofile_fallback() in includes/functions.php, which lets regional
 * locales like es_MX use a bundled translation in the same language.
 */
class TranslationsTest extends WP_UnitTestCase
{
    private function mofile($locale)
    {
        return WP_LANG_DIR . '/plugins/12-step-meeting-list-' . $locale . '.mo';
    }

    private function bundled($locale)
    {
        return TSML_PATH . 'languages/12-step-meeting-list-' . $locale . '.mo';
    }

    public function test_exact_locale_is_used_when_bundled()
    {
        $this->assertSame($this->bundled('es_ES'), tsml_mofile_fallback($this->mofile('es_ES'), '12-step-meeting-list'));
    }

    public function test_regional_variant_falls_back_to_same_language()
    {
        $this->assertSame($this->bundled('es_ES'), tsml_mofile_fallback($this->mofile('es_MX'), '12-step-meeting-list'));
        $this->assertSame($this->bundled('fr_FR'), tsml_mofile_fallback($this->mofile('fr_CA'), '12-step-meeting-list'));
        $this->assertSame($this->bundled('pt_BR'), tsml_mofile_fallback($this->mofile('pt_PT'), '12-step-meeting-list'));
        $this->assertSame($this->bundled('de_DE'), tsml_mofile_fallback($this->mofile('de_DE_formal'), '12-step-meeting-list'));
    }

    public function test_language_only_file_is_used_for_regional_locale()
    {
        $this->assertSame($this->bundled('ja'), tsml_mofile_fallback($this->mofile('ja_JP'), '12-step-meeting-list'));
    }

    public function test_unknown_language_and_other_domains_are_left_alone()
    {
        $this->assertSame($this->mofile('xx_YY'), tsml_mofile_fallback($this->mofile('xx_YY'), '12-step-meeting-list'));
        $other = WP_LANG_DIR . '/plugins/other-plugin-es_MX.mo';
        $this->assertSame($other, tsml_mofile_fallback($other, 'other-plugin'));
    }
}
