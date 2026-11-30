<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Blocks;

defined('ABSPATH') || exit;

/**
 * The sealed letter that answers a sign-up (HOME-09): an envelope on one drawing grid, 172 by 116, in the layers the
 * motion needs (assets/signup-letter.js): the back, the open flap, the sheet with the visitor's address, the pocket, the
 * closed flap and the wax seal with the brand's dot. Its plain state is the sealed envelope, so it is right with no
 * script and with reduced motion; the open flap and the sheet show only while the motion runs.
 *
 * It is decoration: hidden from assistive technology, the words beside it say what happened. The brand colours are in
 * signup/style.css; the tones here are the drawing's own shading.
 *
 * Register id: HOME-09. See specs/066-stage-2-shop-front, slice 5.
 */
final class SignupLetter
{
    private const FLAP   = 'M10,0H162Q172,0,172,8L95,73Q86,80,77,73L0,8Q0,0,10,0Z';
    private const LINING = 'M14,0H158L92,66Q86,72,80,66Z';
    private const FRONT  = 'M2.6,112L75,62.5Q86,55,97,62.5L169.4,112Q166.5,116,162,116H10Q5.5,116,2.6,112Z';
    private const DOT    = 'M692.62,406.81h48.33c8.47,0,14.5,8.22,11.96,16.3l-11.92,38c-1.64,5.23-6.49,8.79-11.97,8.79h-24.75c-5.52,0-10.38-3.6-12-8.87l-11.65-38C678.15,414.97,684.18,406.81,692.62,406.81Z';
    private const WAX    = 'M20,1.5C25,.8,27.6,3.4,31,5.2C34.8,7.2,37.6,9.8,38,14.2C38.3,17.4,39.6,20,38.6,23.6C37.6,27.4,36.8,30.6,33.6,33.2C30.4,35.8,27.6,37.2,23.6,38.2C19.8,39.2,16.4,38.8,12.8,37.2C9,35.6,5.6,33.6,3.6,29.8C1.8,26.4,1,23.2,1.4,19.4C1.8,15.4,2.4,11.8,5.2,8.6C8,5.4,10.6,3.6,14.4,2.4C16.4,1.8,18,1.8,20,1.5Z';

    /** @param string $section The section's id: the drawing's own ids start with it, so two sections never share one. */
    public static function render(string $section): string
    {
        $layer = static fn (string $name, string $inner = ''): string => Section::el('span', ['class' => 'mizzey-signup__' . $name], $inner);
        $line  = static fn (string $n): string => Section::el('span', ['class' => ['mizzey-signup__paper-line', 'mizzey-signup__paper-line--' . $n]]);
        $paper = $layer('paper', $layer('paper-address') . $line('1') . $line('2') . $line('3'));
        $stage = $layer('ground')
            . $layer('back', self::back($section))
            . $layer('flap-open', self::flapOpen($section))
            . $layer('sheet', $paper)
            . $layer('pocket', self::pocket($section))
            . $layer('flap', self::flap($section))
            . $layer('seal', self::seal());

        return Section::el('span', ['class' => 'mizzey-signup__letter', 'aria-hidden' => 'true'], $layer('stage', $stage));
    }

    private static function svg(string $inner, string $box = '0 0 172 116'): string
    {
        return Section::el('svg', ['viewBox' => $box, 'focusable' => 'false'], $inner);
    }

    /** @param array<string,string> $attributes */
    private static function path(string $shape, array $attributes): string
    {
        return Section::el('path', ['d' => $shape] + $attributes);
    }

    private static function fill(string $section, string $name): string
    {
        return sprintf('url(#%s-%s)', $section, $name);
    }

    /**
     * @param array{0:string,1:string,2:string,3:string} $line  from x, y to x, y
     * @param array<string,string>                       $stops offset to tone
     */
    private static function gradient(string $section, string $name, array $line, array $stops): string
    {
        $inner = '';
        foreach ($stops as $offset => $tone) {
            $inner .= Section::el('stop', ['offset' => (string) $offset] + ('brand' === $tone ? ['class' => 'mizzey-signup__tone-brand'] : ['stop-color' => $tone]));
        }

        return Section::el('linearGradient', ['id' => $section . '-' . $name, 'x1' => $line[0], 'y1' => $line[1], 'x2' => $line[2], 'y2' => $line[3]], $inner);
    }

    /** The inside of the envelope, and the tones every layer draws with. */
    private static function back(string $section): string
    {
        $down = ['0', '0', '0', '1'];
        $dot  = static fn (string $move): string => Section::el('g', ['transform' => 'scale(.085)translate(' . $move . ')', 'fill' => '#BCCAEC'], self::path(self::DOT, []));
        $defs = self::gradient($section, 'inside', $down, ['0' => '#16224A', '1' => '#22356A'])
            . self::gradient($section, 'left', ['0', '0', '1', '0'], ['0' => '#2C4382', '1' => '#203262'])
            . self::gradient($section, 'right', ['1', '0', '0', '0'], ['0' => '#243A73', '1' => '#1C2C58'])
            . self::gradient($section, 'front', $down, ['0' => '#34509A', '.5' => '#2B4283', '1' => 'brand'])
            . self::gradient($section, 'outside', $down, ['0' => '#2A4182', '.75' => '#34509A', '1' => '#3B58A6'])
            . Section::el('pattern', ['id' => $section . '-dots', 'width' => '18', 'height' => '16', 'patternUnits' => 'userSpaceOnUse', 'patternTransform' => 'rotate(180)'], $dot('-660,-390') . $dot('-554,-296'));

        return self::svg(Section::el('defs', [], $defs) . Section::el('rect', ['width' => '172', 'height' => '116', 'rx' => '10', 'fill' => self::fill($section, 'inside')]));
    }

    private static function flapOpen(string $section): string
    {
        return self::svg(
            self::path(self::FLAP, ['fill' => '#2A4182'])
            . self::path(self::LINING, ['fill' => '#DDE5F7'])
            . self::path(self::LINING, ['fill' => self::fill($section, 'dots')])
        );
    }

    private static function pocket(string $section): string
    {
        return self::svg(
            self::path('M0,4L86,72L10,116Q0,116,0,106Z', ['fill' => self::fill($section, 'left')])
            . self::path('M172,4L86,72L162,116Q172,116,172,106Z', ['fill' => self::fill($section, 'right')])
            . self::path(self::FRONT, ['class' => 'mizzey-signup__pocket-front', 'fill' => self::fill($section, 'front')])
            . self::path('M4,111L75,62.5Q86,55,97,62.5L168,111', ['fill' => 'none', 'stroke' => '#fff', 'stroke-opacity' => '.16'])
        );
    }

    private static function flap(string $section): string
    {
        return self::svg(
            self::path(self::FLAP, ['fill' => self::fill($section, 'outside')])
            . self::path('M1,9L77,73Q86,80,95,73L171,9', ['fill' => 'none', 'stroke' => '#fff', 'stroke-opacity' => '.22'])
        );
    }

    /** The wax, its pressed ring, and the brand's dot raised in it. */
    private static function seal(): string
    {
        $edge = static fn (string $shape, string $tone, string $opacity): string => self::path($shape, ['fill' => 'none', 'stroke' => $tone, 'stroke-opacity' => $opacity, 'stroke-width' => '1.4', 'stroke-linecap' => 'round']);
        $dot  = self::path(self::DOT, ['fill' => '#000', 'fill-opacity' => '.22', 'transform' => 'translate(0,-4)'])
            . self::path(self::DOT, ['fill' => '#fff', 'fill-opacity' => '.34', 'transform' => 'translate(0,4)'])
            . self::path(self::DOT, ['fill' => '#F45E3D']);

        return self::svg(
            self::path(self::WAX, ['class' => 'mizzey-signup__wax'])
            . Section::el('circle', ['cx' => '20', 'cy' => '20', 'r' => '14.5', 'fill' => '#000', 'fill-opacity' => '.07'])
            . $edge('M7.5,24A13.5,13.5,0,0,0,32.5,24', '#fff', '.3')
            . $edge('M6.6,17A14,14,0,0,1,33.4,17', '#000', '.16')
            . Section::el('g', ['transform' => 'translate(20,21.1)scale(.205)translate(-716.7,-438.3)'], $dot),
            '0 0 40 40'
        );
    }
}
