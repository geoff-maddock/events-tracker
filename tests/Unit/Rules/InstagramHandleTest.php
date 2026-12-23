<?php

namespace Tests\Unit\Rules;

use App\Rules\InstagramHandle;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * What a pasted Instagram value is cleaned to (#2600).
 */
class InstagramHandleTest extends TestCase
{
    /**
     * @return array<string, array{0: ?string, 1: ?string, 2: ?string}>
     */
    public static function values(): array
    {
        // raw, normalized, parsed
        return [
            'bare' => ['arcanecity', 'arcanecity', 'arcanecity'],
            'at sign' => ['@arcanecity', 'arcanecity', 'arcanecity'],
            'full-width at sign' => ['＠arcanecity', 'arcanecity', 'arcanecity'],
            'trailing slash' => ['arcane.city_/', 'arcane.city_', 'arcane.city_'],
            'full url' => ['https://www.instagram.com/arcanecity/', 'arcanecity', 'arcanecity'],
            'url with share query' => ['https://instagram.com/arcanecity?igsh=abc123', 'arcanecity', 'arcanecity'],
            'mobile host' => ['http://m.instagram.com/arcanecity', 'arcanecity', 'arcanecity'],
            'short host' => ['instagr.am/arcanecity', 'arcanecity', 'arcanecity'],
            'spaces' => ['  @arcanecity  ', 'arcanecity', 'arcanecity'],
            'empty' => ['', null, null],
            'only an at sign' => ['@', null, null],
            'url without a name' => ['https://www.instagram.com/', null, null],
            'null' => [null, null, null],
            'placeholder with a slash' => ['n/a', 'n/a', null],
            'hyphen' => ['bbby-rat', 'bbby-rat', null],
            'trailing slashes and a query' => ['zzname//?utm=1', 'zzname', 'zzname'],
            'street address' => ['123 Main St, Pittsburgh', '123 Main St, Pittsburgh', null],
            'too long' => [str_repeat('a', 31), str_repeat('a', 31), null],
        ];
    }

    #[Test]
    #[DataProvider('values')]
    public function a_pasted_value_is_cleaned_to_the_bare_handle(?string $raw, ?string $normalized, ?string $parsed): void
    {
        $this->assertSame($normalized, InstagramHandle::normalize($raw));
        $this->assertSame($parsed, InstagramHandle::parse($raw));
    }

    #[Test]
    public function request_input_is_normalized_in_place_including_nested_fields(): void
    {
        $request = Request::create('/', 'POST', [
            'instagram_username' => 'https://www.instagram.com/zztop/',
            'profile' => ['instagram_username' => '@zznested', 'bio' => 'kept'],
        ]);

        InstagramHandle::normalizeInput($request);
        InstagramHandle::normalizeInput($request, 'profile.instagram_username');
        InstagramHandle::normalizeInput($request, 'missing_field');

        $this->assertSame('zztop', $request->input('instagram_username'));
        $this->assertSame(['instagram_username' => 'zznested', 'bio' => 'kept'], $request->input('profile'));
        $this->assertFalse($request->has('missing_field'));
    }
}
