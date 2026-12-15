<?php

it('resolves baseline translation keys across en, ur-Latn, and ur locales', function (string $locale) {
    $keys = ['app_name', 'welcome', 'login', 'logout', 'dashboard'];

    foreach ($keys as $key) {
        $translationKey = "messages.{$key}";
        $translated = __($translationKey, [], $locale);

        expect($translated)
            ->toBeString()
            ->not->toBeEmpty()
            ->not->toBe($translationKey);
    }
})->with(['en', 'ur-Latn', 'ur']);

it('keeps baseline translation keys consistent across all locales', function () {
    $englishKeys = array_keys(require base_path('lang/en/messages.php'));
    $romanUrduKeys = array_keys(require base_path('lang/ur-Latn/messages.php'));
    $urduKeys = array_keys(require base_path('lang/ur/messages.php'));

    expect($romanUrduKeys)->toEqual($englishKeys)
        ->and($urduKeys)->toEqual($englishKeys);
});
