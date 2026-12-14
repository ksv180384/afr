<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class MinContentLength implements ValidationRule
{
    const MIN_CONTENT_LEN = 2;

    /**
     * Run the validation rule.
     *
     * @param  \Closure(string, ?string=): \Illuminate\Translation\PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // A disclosure label is a control, not part of the author's text.
        $content = preg_replace('~<summary>.*?</summary>~is', '', $value);
        $text = html_entity_decode(strip_tags($content), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[\s\p{Z}\p{Cf}]+/u', '', $text);
        if (mb_strlen($text) < self::MIN_CONTENT_LEN) {
            $fail('Введите хотя бы два символа текста.');
        }
    }
}
