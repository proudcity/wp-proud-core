<?php

use PHPUnit\Framework\TestCase;

/**
 * Tests for the render-time autocomplete helpers in
 * plugin_override/gravityforms/proud-gravityforms.php (wp-proudcity#3021 and #3040,
 * WCAG 2.1 SC 1.3.5). Fields are plain stdClass objects; GF is not loaded.
 */
class GravityFormsAutocompleteTest extends TestCase
{
    private function field(string $type, array $props = []): stdClass
    {
        $f = new stdClass();
        $f->type = $type;
        foreach ($props as $k => $v) {
            $f->$k = $v;
        }
        return $f;
    }

    private function inputs(int $fieldId, array $suffixes, array $existing = []): array
    {
        $out = [];
        foreach ($suffixes as $s) {
            $input = ['id' => $fieldId . '.' . $s, 'label' => 'x'];
            if (isset($existing[ $s ])) {
                $input['autocompleteAttribute'] = $existing[ $s ];
            }
            $out[] = $input;
        }
        return $out;
    }

    private function tokens(stdClass $f): array
    {
        $out = [];
        foreach ($f->inputs as $input) {
            $out[ $input['id'] ] = $input['autocompleteAttribute'] ?? null;
        }
        return $out;
    }

    private function render(object $f): object
    {
        $form = \Proud\Gform\proud_gform_autocomplete_pre_render(['fields' => [$f]]);
        return $form['fields'][0];
    }

    public function test_name_advanced_inputs_get_tokens(): void
    {
        $f   = $this->field('name', ['nameFormat' => 'advanced', 'inputs' => $this->inputs(4, [2, 3, 4, 6, 8])]);
        $out = $this->render($f);

        $this->assertTrue($out->enableAutocomplete);
        $this->assertSame([
            '4.2' => 'honorific-prefix',
            '4.3' => 'given-name',
            '4.4' => 'additional-name',
            '4.6' => 'family-name',
            '4.8' => 'honorific-suffix',
        ], $this->tokens($out));
    }

    public function test_name_extended_format_is_handled(): void
    {
        $f   = $this->field('name', ['nameFormat' => 'extended', 'inputs' => $this->inputs(4, [3, 6])]);
        $out = $this->render($f);

        $this->assertSame(['4.3' => 'given-name', '4.6' => 'family-name'], $this->tokens($out));
    }

    public function test_simple_and_normal_name_formats_untouched(): void
    {
        foreach (['simple', 'normal', '', 'something-else'] as $format) {
            $f = $this->field('name', ['nameFormat' => $format, 'inputs' => $this->inputs(4, [3, 6])]);
            $this->assertSame($f, $this->render($f), "format '{$format}'");
            $this->assertFalse(isset($f->enableAutocomplete));
        }
        $noFormat = $this->field('name', ['inputs' => $this->inputs(4, [3, 6])]);
        $this->assertSame($noFormat, $this->render($noFormat));
    }

    public function test_address_inputs_mapped_and_unknown_suffix_untouched(): void
    {
        $f   = $this->field('address', ['inputs' => $this->inputs(7, [1, 2, 3, 4, 5, 6, 9])]);
        $out = $this->render($f);

        $this->assertTrue($out->enableAutocomplete);
        $this->assertSame([
            '7.1' => 'address-line1',
            '7.2' => 'address-line2',
            '7.3' => 'address-level2',
            '7.4' => 'address-level1',
            '7.5' => 'postal-code',
            '7.6' => 'country-name',
            '7.9' => null,
        ], $this->tokens($out));
    }

    public function test_email_single(): void
    {
        $out = $this->render($this->field('email'));

        $this->assertTrue($out->enableAutocomplete);
        $this->assertSame('email', $out->autocompleteAttribute);
    }

    public function test_email_confirmation_both_inputs(): void
    {
        $f   = $this->field('email', [
            'emailConfirmEnabled' => true,
            'inputs'              => [['id' => '5'], ['id' => '5.2']],
        ]);
        $out = $this->render($f);

        $this->assertSame('email', $out->autocompleteAttribute);
        $this->assertSame(['5' => 'email', '5.2' => 'email'], $this->tokens($out));
    }

    public function test_email_confirmation_with_null_inputs_does_not_error(): void
    {
        $out = $this->render($this->field('email', ['emailConfirmEnabled' => true, 'inputs' => null]));

        $this->assertSame('email', $out->autocompleteAttribute);
        $this->assertNull($out->inputs);
    }

    public function test_phone_and_website(): void
    {
        $this->assertSame('tel', $this->render($this->field('phone'))->autocompleteAttribute);
        $website = $this->field('website', ['autocompleteAttribute' => 'url']);
        $this->assertSame($website, $this->render($website), 'website gets no automatic token');
        $this->assertTrue($this->render($this->field('phone'))->enableAutocomplete);
    }

    public function test_admin_tokens_preserved_including_off(): void
    {
        $f   = $this->field('name', [
            'nameFormat' => 'advanced', 'enableAutocomplete' => true,
            'inputs'     => $this->inputs(4, [3, 6], [3 => 'nickname', 6 => 'off']),
        ]);
        $out = $this->render($f);
        $this->assertSame(['4.3' => 'nickname', '4.6' => 'off'], $this->tokens($out));

        $phone = $this->render($this->field('phone', ['autocompleteAttribute' => 'off', 'enableAutocomplete' => false]));
        $this->assertSame('tel', $phone->autocompleteAttribute);
        $this->assertTrue($phone->enableAutocomplete);
    }

    public function test_already_enabled_field_keeps_its_token(): void
    {
        $out = $this->render($this->field('email', ['enableAutocomplete' => true, 'autocompleteAttribute' => 'username']));

        $this->assertSame('username', $out->autocompleteAttribute);
        $this->assertTrue($out->enableAutocomplete);
    }

    public function test_blank_and_whitespace_tokens_are_filled(): void
    {
        foreach (['', '   ', null, false] as $blank) {
            $out = $this->render($this->field('phone', ['autocompleteAttribute' => $blank]));
            $this->assertSame('tel', $out->autocompleteAttribute);
        }

        $f   = $this->field('address', ['inputs' => $this->inputs(7, [1, 2], [1 => '', 2 => ' '])]);
        $out = $this->render($f);
        $this->assertSame(['7.1' => 'address-line1', '7.2' => 'address-line2'], $this->tokens($out));
    }

    public function test_non_allowlisted_types_return_same_object(): void
    {
        foreach (['text', 'textarea', 'select', 'creditcard', 'stripe_creditcard', 'product', 'hidden', 'number'] as $type) {
            $f = $this->field($type, ['inputs' => $this->inputs(9, [1, 3])]);
            $this->assertSame($f, $this->render($f), $type);
            $this->assertFalse(isset($f->enableAutocomplete), $type);
            $this->assertSame([ '9.1' => null, '9.3' => null ], $this->tokens($f), $type);
        }
    }

    public function test_original_field_is_not_mutated(): void
    {
        $f   = $this->field('name', ['nameFormat' => 'advanced', 'inputs' => $this->inputs(4, [3])]);
        $out = $this->render($f);

        $this->assertNotSame($f, $out);
        $this->assertFalse(isset($f->enableAutocomplete));
        $this->assertSame(['4.3' => null], $this->tokens($f));
    }

    public function test_idempotent(): void
    {
        $f     = $this->field('address', ['inputs' => $this->inputs(7, [1, 2, 3, 4, 5, 6])]);
        $once  = \Proud\Gform\proud_gform_autocomplete_pre_render(['fields' => [$f]]);
        $twice = \Proud\Gform\proud_gform_autocomplete_pre_render($once);

        $this->assertEquals($once, $twice);
    }

    public function test_form_without_usable_fields_unchanged(): void
    {
        $this->assertSame(['id' => 1], \Proud\Gform\proud_gform_autocomplete_pre_render(['id' => 1]));
        $this->assertSame(['fields' => 'nope'], \Proud\Gform\proud_gform_autocomplete_pre_render(['fields' => 'nope']));
        $this->assertSame(['fields' => []], \Proud\Gform\proud_gform_autocomplete_pre_render(['fields' => []]));
    }

    public function test_token_with_quote_and_handler_is_replaced(): void
    {
        $bad = 'x" onfocus="alert(1)';
        $out = $this->render($this->field('phone', ['autocompleteAttribute' => $bad]));
        $this->assertSame('tel', $out->autocompleteAttribute);

        $f   = $this->field('address', ['inputs' => $this->inputs(7, [1], [1 => $bad])]);
        $this->assertSame(['7.1' => 'address-line1'], $this->tokens($this->render($f)));
    }

    public function test_array_token_is_replaced(): void
    {
        $out = $this->render($this->field('email', ['autocompleteAttribute' => ['email']]));
        $this->assertSame('email', $out->autocompleteAttribute);

        $f   = $this->field('name', ['nameFormat' => 'advanced', 'inputs' => $this->inputs(4, [3], [3 => ['a']])]);
        $this->assertSame(['4.3' => 'given-name'], $this->tokens($this->render($f)));
    }

    public function test_invalid_token_in_unmapped_slot_is_emptied(): void
    {
        $f   = $this->field('address', ['enableAutocomplete' => true, 'inputs' => $this->inputs(7, [9], [9 => '"><script>'])]);
        $this->assertSame(['7.9' => ''], $this->tokens($this->render($f)));
    }

    public function test_off_and_multi_token_values_kept(): void
    {
        $out = $this->render($this->field('email', ['enableAutocomplete' => true, 'autocompleteAttribute' => 'section-a email']));
        $this->assertSame('section-a email', $out->autocompleteAttribute);
        $this->assertSame('off', $this->render($this->field('website', ['enableAutocomplete' => true, 'autocompleteAttribute' => 'off']))->autocompleteAttribute);
    }

    private function section(int $base): array
    {
        return [
            $this->field('name', ['id' => $base + 1, 'nameFormat' => 'advanced', 'inputs' => $this->inputs($base + 1, [3, 6])]),
            $this->field('email', ['id' => $base + 2]),
            $this->field('phone', ['id' => $base + 3, 'phoneFormat' => 'standard']),
            $this->field('address', ['id' => $base + 4, 'inputs' => $this->inputs($base + 4, [1, 3])]),
            $this->field('website', ['id' => $base + 5]),
        ];
    }

    private function twoSectionFields(): array
    {
        return array_merge(
            [$this->field('section')],
            $this->section(10),
            [$this->field('text'), $this->field('page'), $this->field('section')],
            $this->section(20)
        );
    }

    public function test_phone_standard_gets_tel_national_others_tel(): void
    {
        $this->assertSame('tel-national', $this->render($this->field('phone', ['phoneFormat' => 'standard']))->autocompleteAttribute);
        foreach (['international', 'formatted', 'bogus', null] as $format) {
            $this->assertSame('tel', $this->render($this->field('phone', ['phoneFormat' => $format]))->autocompleteAttribute, (string) $format);
        }
    }

    public function test_phone_input_mask_gets_tel_national(): void
    {
        $f = $this->field('phone', ['inputMask' => true, 'inputMaskValue' => '(999) 999-9999']);
        $this->assertSame('tel-national', $this->render($f)->autocompleteAttribute);
    }

    public function test_phone_custom_format_mask(): void
    {
        $masked = new class {
            public $type = 'phone';
            public $enableAutocomplete;
            public $autocompleteAttribute;
            public function get_phone_format() { return ['mask' => '999-999-9999']; }
        };
        $unmasked = new class {
            public $type = 'phone';
            public $enableAutocomplete;
            public $autocompleteAttribute;
            public function get_phone_format() { return ['mask' => false]; }
        };
        $this->assertSame('tel-national', $this->render($masked)->autocompleteAttribute);
        $this->assertSame('tel', $this->render($unmasked)->autocompleteAttribute);
    }

    public function test_gf_default_tokens_ignored_when_autocomplete_off(): void
    {
        // Form editor saves GF defaults even with Enable Autocomplete off (Sonoma form 162).
        $phone = $this->field('phone', ['phoneFormat' => 'standard', 'enableAutocomplete' => false, 'autocompleteAttribute' => 'tel']);
        $name  = $this->field('name', ['nameFormat' => 'advanced', 'enableAutocomplete' => false, 'inputs' => $this->inputs(1, [3, 6], [3 => 'nickname', 6 => '"><b>'])]);
        $this->assertSame('tel-national', $this->render($phone)->autocompleteAttribute);
        $this->assertSame(['1.3' => 'given-name', '1.6' => 'family-name'], $this->tokens($this->render($name)));
    }

    public function test_stored_values_ignored_when_autocomplete_off(): void
    {
        foreach ([[], ['enableAutocomplete' => false]] as $off) {
            $phone = $this->render($this->field('phone', $off + ['autocompleteAttribute' => '"><script>']));
            $this->assertSame('tel', $phone->autocompleteAttribute);
            $email = $this->render($this->field('email', $off + ['autocompleteAttribute' => ['x']]));
            $this->assertSame('email', $email->autocompleteAttribute);
            $addr = $this->render($this->field('address', $off + ['inputs' => $this->inputs(7, [9], [9 => '"><b>'])]));
            $this->assertSame(['7.9' => null], $this->tokens($addr));
        }
    }

    public function test_website_admin_token_still_sanitized(): void
    {
        $ok  = $this->render($this->field('website', ['enableAutocomplete' => true, 'autocompleteAttribute' => 'url']));
        $bad = $this->render($this->field('website', ['enableAutocomplete' => true, 'autocompleteAttribute' => 'x" onfocus="y']));
        $this->assertSame('url', $ok->autocompleteAttribute);
        $this->assertSame('', $bad->autocompleteAttribute);
    }

    public function test_admin_tel_and_off_kept_on_standard_phone(): void
    {
        $tel = $this->render($this->field('phone', ['phoneFormat' => 'standard', 'enableAutocomplete' => true, 'autocompleteAttribute' => 'tel']));
        $off = $this->render($this->field('phone', ['phoneFormat' => 'standard', 'enableAutocomplete' => true, 'autocompleteAttribute' => 'off']));
        $this->assertSame('tel', $tel->autocompleteAttribute);
        $this->assertSame('off', $off->autocompleteAttribute);
    }

    public function test_only_first_field_of_each_kind_gets_tokens(): void
    {
        $fields = $this->twoSectionFields();
        $out    = \Proud\Gform\proud_gform_autocomplete_pre_render(['fields' => $fields])['fields'];

        $this->assertSame(['11.3' => 'given-name', '11.6' => 'family-name'], $this->tokens($out[1]));
        $this->assertSame('email', $out[2]->autocompleteAttribute);
        $this->assertSame('tel-national', $out[3]->autocompleteAttribute);
        $this->assertSame(['14.1' => 'address-line1', '14.3' => 'address-level2'], $this->tokens($out[4]));
        $this->assertSame($fields[5], $out[5]);

        foreach ([9, 10, 11, 12, 13] as $i) {
            $this->assertSame($fields[ $i ], $out[ $i ], "field index {$i}");
            $this->assertFalse(isset($out[ $i ]->enableAutocomplete), "field index {$i}");
        }
    }

    public function test_later_field_admin_token_kept_and_invalid_blanked(): void
    {
        $admin   = $this->field('email', ['enableAutocomplete' => true, 'autocompleteAttribute' => 'section-b email']);
        $invalid = $this->field('phone', ['enableAutocomplete' => true, 'autocompleteAttribute' => 'x" onfocus="y']);
        $addr    = $this->field('address', ['enableAutocomplete' => true, 'inputs' => $this->inputs(7, [1, 3], [1 => 'off', 3 => '"><b>'])]);
        $form    = \Proud\Gform\proud_gform_autocomplete_pre_render(['fields' => [
            $this->field('email'), $this->field('phone'), $this->field('address'), $admin, $invalid, $addr,
        ]])['fields'];

        $this->assertSame('section-b email', $form[3]->autocompleteAttribute);
        $this->assertTrue($form[3]->enableAutocomplete);
        $this->assertSame('', $form[4]->autocompleteAttribute);
        $this->assertTrue($form[4]->enableAutocomplete);
        $this->assertSame(['7.1' => 'off', '7.3' => ''], $this->tokens($form[5]));
    }

    public function test_later_field_with_autocomplete_disabled_left_alone(): void
    {
        $stale = $this->field('email', ['enableAutocomplete' => false, 'autocompleteAttribute' => 'email']);
        $out   = \Proud\Gform\proud_gform_autocomplete_pre_render(['fields' => [$this->field('email'), $stale]])['fields'];

        $this->assertSame($stale, $out[1]);
        $this->assertFalse($out[1]->enableAutocomplete);
    }

    public function test_simple_name_claims_the_kind(): void
    {
        $simple   = $this->field('name', ['nameFormat' => 'simple']);
        $advanced = $this->field('name', ['nameFormat' => 'advanced', 'inputs' => $this->inputs(4, [3])]);
        $out      = \Proud\Gform\proud_gform_autocomplete_pre_render(['fields' => [$simple, $advanced]])['fields'];

        $this->assertSame($simple, $out[0]);
        $this->assertSame($advanced, $out[1]);
    }

    public function test_hidden_and_administrative_fields_do_not_claim(): void
    {
        foreach (['hidden', 'administrative'] as $vis) {
            $first  = $this->field('email', ['visibility' => $vis]);
            $second = $this->field('email', ['visibility' => 'visible']);
            $out    = \Proud\Gform\proud_gform_autocomplete_pre_render(['fields' => [$first, $second]])['fields'];

            $this->assertSame($first, $out[0], $vis);
            $this->assertSame('email', $out[1]->autocompleteAttribute, $vis);
        }
    }

    public function test_multi_field_form_idempotent_and_originals_untouched(): void
    {
        $fields = $this->twoSectionFields();
        $before = unserialize(serialize($fields));
        $once   = \Proud\Gform\proud_gform_autocomplete_pre_render(['fields' => $fields]);
        $twice  = \Proud\Gform\proud_gform_autocomplete_pre_render($once);

        $this->assertEquals($once, $twice);
        $this->assertEquals($before, $fields);
    }
}
