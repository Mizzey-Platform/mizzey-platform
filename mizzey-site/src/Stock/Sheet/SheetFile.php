<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Stock\Sheet;

defined('ABSPATH') || exit;

use MizzeySite\Catalogue\Import\Workbook;
use ZipArchive;

/**
 * The stock sheet as a file: the limits on one that is uploaded, reading it, and writing the one that is downloaded.
 *
 * An uploaded file is not trusted. Its size, the size its parts unpack to, the number of parts and tags, any document
 * type or entity, any encoding but UTF-8 and any cell far to the right are all checked before a part is parsed, because
 * the workbook reader (written for the client's own product sheet) loads each part whole. A file refused is a
 * \DomainException whose message is a code; the screen says it in words. No path is taken from the file, and nothing of
 * it is kept here.
 *
 * See specs/093-own-stock-sheet-and-returns, FR-002 and FR-004.
 */
final class SheetFile
{
    public const MAX_BYTES    = 2 * 1024 * 1024;
    public const MAX_ROWS     = 5000;
    public const MAX_UNPACKED = 25 * 1024 * 1024;
    public const MAX_COUNT    = 999999;

    /** A workbook of 5,000 rows has a few parts; its tags are what fills the memory once parsed. */
    private const MAX_PARTS = 500;
    private const MAX_TAGS  = 1500000;

    private const MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const RELS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const PKG  = 'http://schemas.openxmlformats.org/package/2006';

    /**
     * The two columns of an uploaded sheet, each row with its place in the file. A line with neither is left out.
     *
     * @param string $path PHP's own copy of the upload.
     * @param string $name The name the browser gave, read for its ending only.
     * @return list<array{place:string,sku:string,counted:string}>
     *
     * @throws \DomainException When the file is refused; the message is the reason's code.
     */
    public static function read(string $path, string $name): array
    {
        $size = @filesize($path); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- false is handled.
        if ($size === false) {
            throw new \DomainException('unreadable');
        }
        if ($size > self::MAX_BYTES) {
            throw new \DomainException('too_big');
        }
        $type = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ($type === 'xlsx') {
            return self::readWorkbook($path);
        }
        // A workbook named .csv is said to be the wrong type, not a sheet with no columns.
        if ($type !== 'csv' || file_get_contents($path, false, null, 0, 4) === "PK\x03\x04") {
            throw new \DomainException('wrong_type');
        }

        return self::readCsv($path);
    }

    /**
     * What a Counted cell says: a whole number from 0 to 999999, null when it is blank, false when it is anything else.
     * Arabic-Indic and Persian digits are digits, spaces around are dropped, and "10.0" is 10.
     */
    public static function number(string $cell): int|false|null
    {
        $text = self::trim(strtr($cell, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]));
        if ($text === '') {
            return null;
        }
        if (preg_match('/^0*([0-9]{1,7})(?:\.0+)?$/D', $text, $found) !== 1 || (int) $found[1] > self::MAX_COUNT) {
            return false;
        }

        return (int) $found[1];
    }

    /**
     * A workbook of one tab, every text written as text, so a spreadsheet keeps leading zeros and runs no formula.
     *
     * @param list<string>                $header
     * @param list<list<string|int|null>> $rows
     *
     * @throws \RuntimeException When the file cannot be made.
     */
    public static function workbook(array $header, array $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'mzs');
        if ($path === false) {
            throw new \RuntimeException('no temporary file');
        }
        try {
            $zip = new ZipArchive();
            if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('no workbook');
            }
            $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
            $zip->addFromString('[Content_Types].xml', $xml . '<Types xmlns="' . self::PKG . '/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
            $zip->addFromString('_rels/.rels', $xml . '<Relationships xmlns="' . self::PKG . '/relationships"><Relationship Id="rId1" Type="' . self::RELS . '/officeDocument" Target="xl/workbook.xml"/></Relationships>');
            $zip->addFromString('xl/workbook.xml', $xml . '<workbook xmlns="' . self::MAIN . '" xmlns:r="' . self::RELS . '"><sheets><sheet name="Stock" sheetId="1" r:id="rId1"/></sheets></workbook>');
            $zip->addFromString('xl/_rels/workbook.xml.rels', $xml . '<Relationships xmlns="' . self::PKG . '/relationships"><Relationship Id="rId1" Type="' . self::RELS . '/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
            $zip->addFromString('xl/worksheets/sheet1.xml', $xml . self::sheet([$header, ...$rows]));
            if (! $zip->close()) {
                throw new \RuntimeException('no workbook');
            }

            return (string) file_get_contents($path);
        } finally {
            @unlink($path); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- our own temporary file.
        }
    }

    /**
     * The same sheet as CSV, for a server with no zip support: UTF-8 with a byte-order mark, and an apostrophe before a
     * text a spreadsheet would run as a formula.
     *
     * @param list<string>                $header
     * @param list<list<string|int|null>> $rows
     */
    public static function csv(array $header, array $rows): string
    {
        $file = fopen('php://temp', 'r+b');
        foreach ([$header, ...$rows] as $row) {
            fputcsv($file, array_map(static fn (string|int|null $cell): string => is_string($cell) && preg_match('/^[=+\-@\t\r\n]/', $cell) === 1 ? "'" . $cell : (string) $cell, $row), ',', '"', '', "\r\n");
        }
        rewind($file);
        $text = "\xEF\xBB\xBF" . stream_get_contents($file);
        fclose($file);

        return $text;
    }

    /** Spaces around a cell, the non-breaking and direction marks a spreadsheet leaves among them. */
    private static function trim(string $cell): string
    {
        $text = preg_replace('/^[\s\x{00A0}\x{200B}\x{200E}\x{200F}\x{FEFF}]+|[\s\x{00A0}\x{200B}\x{200E}\x{200F}\x{FEFF}]+$/u', '', $cell);

        return $text ?? trim($cell);
    }

    /** @return list<array{place:string,sku:string,counted:string}> */
    private static function readWorkbook(string $path): array
    {
        self::guard($path);
        try {
            $book = Workbook::read($path, self::MAX_ROWS + 1);
        } catch (\Throwable $e) {
            throw new \DomainException(self::otherTab($e->getMessage()) ? 'other_tab' : 'unreadable');
        }
        if (count($book['rows']) > self::MAX_ROWS) {
            throw new \DomainException('too_many_rows');
        }
        [$sku, $counted] = self::columns($book['header']);
        $tabs            = count(array_unique(array_column($book['rows'], 'tab'))) > 1;
        $rows            = [];
        foreach ($book['rows'] as $row) {
            $rows[] = self::row(($tabs ? mb_substr($row['tab'], 0, 40) . ', ' : '') . $row['row'], $row['cells'], $sku, $counted);
        }

        return array_values(array_filter($rows));
    }

    /** Whether the reader stopped at a tab with other columns. It says so only in words, so they are compared. */
    private static function otherTab(string $message): bool
    {
        /* translators: 1: the tab, 2: the columns it lacks, 3: the columns the first tab lacks. */
        $words = __('The tab "%1$s" does not have the same columns as the first tab. Missing: %2$s. Not in the first tab: %3$s. Give every tab the same header row.', 'mizzey-site');

        return preg_match('/^' . preg_replace('/%\d\\\\\$s/', '.*', preg_quote($words, '/')) . '$/su', $message) === 1;
    }

    /** @return list<array{place:string,sku:string,counted:string}> */
    private static function readCsv(string $path): array
    {
        $text = (string) file_get_contents($path);
        if (str_starts_with($text, "\xEF\xBB\xBF")) {
            $text = substr($text, 3);
        }
        $file = fopen('php://temp', 'r+b');
        fwrite($file, $text);
        rewind($file);
        try {
            $first = (string) fgets($file);
            $marks = [',' => 0, ';' => 0, "\t" => 0];
            foreach (array_keys($marks) as $mark) {
                $marks[$mark] = count(array_intersect(self::names(str_getcsv(rtrim($first, "\r\n"), $mark, '"', '')), ['sku', 'counted', 'quantity']));
            }
            arsort($marks);
            $mark = (string) array_key_first($marks);
            rewind($file);
            [$sku, $counted] = self::columns((array) fgetcsv($file, 0, $mark, '"', ''));
            $rows            = [];
            $lines           = 0;
            for ($place = 2; ($cells = fgetcsv($file, 0, $mark, '"', '')) !== false; ++$place) {
                $cells = array_map('strval', $cells);
                if (trim(implode('', $cells)) === '') {
                    continue;
                }
                if (++$lines > self::MAX_ROWS) {
                    throw new \DomainException('too_many_rows');
                }
                // The apostrophe csv() puts before such a text is not part of the SKU.
                $cells[$sku] = (string) preg_replace('/^\'(?=[=+\-@\t\r\n])/', '', $cells[$sku] ?? '');
                $rows[]      = self::row((string) $place, $cells, $sku, $counted);
            }

            return array_values(array_filter($rows));
        } finally {
            fclose($file);
        }
    }

    /**
     * @param list<string> $cells
     * @return array{place:string,sku:string,counted:string}|null
     */
    private static function row(string $place, array $cells, int $sku, int $counted): ?array
    {
        $row = ['place' => $place, 'sku' => self::trim(mb_scrub($cells[$sku] ?? '', 'UTF-8')), 'counted' => self::trim(mb_scrub($cells[$counted] ?? '', 'UTF-8'))];

        return $row['sku'] === '' && $row['counted'] === '' ? null : $row;
    }

    /**
     * Where the two columns stand. Counted is read before Quantity when a sheet has both.
     *
     * @param array<int,mixed> $header
     * @return array{0:int,1:int}
     */
    private static function columns(array $header): array
    {
        $names   = self::names($header);
        $sku     = array_keys($names, 'sku', true);
        $counted = array_keys($names, 'counted', true) ?: array_keys($names, 'quantity', true);
        if ($sku === [] || $counted === []) {
            throw new \DomainException('no_columns');
        }
        if (count($sku) > 1 || count($counted) > 1) {
            throw new \DomainException('two_columns');
        }

        return [$sku[0], $counted[0]];
    }

    /**
     * @param array<int,mixed> $header
     * @return list<string>
     */
    private static function names(array $header): array
    {
        return array_values(array_map(static fn ($name): string => strtolower(self::trim((string) $name)), $header));
    }

    /**
     * Refuses a workbook that would be dangerous or too large to parse, before anything in it is parsed. A part's
     * declared size is what PHP reads of it at most, so the sum of them is what the whole file can unpack to.
     */
    private static function guard(string $path): void
    {
        if (! class_exists(ZipArchive::class)) {
            throw new \DomainException('no_zip');
        }
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new \DomainException('unreadable');
        }
        try {
            $unpacked = 0;
            for ($i = 0; $i < $zip->numFiles; ++$i) {
                $unpacked += (int) ($zip->statIndex($i)['size'] ?? self::MAX_UNPACKED + 1);
                if ($unpacked > self::MAX_UNPACKED || $i >= self::MAX_PARTS) {
                    throw new \DomainException('too_large_unpacked');
                }
            }
            $tags  = 0;
            $lines = 0;
            for ($i = 0; $i < $zip->numFiles; ++$i) {
                $name = strtolower((string) $zip->getNameIndex($i));
                if (! str_ends_with($name, '.xml') && ! str_ends_with($name, '.rels')) {
                    continue;
                }
                $part = $zip->getFromIndex($i);
                if ($part === false || ! self::plain($part) || ($name === 'xl/_rels/workbook.xml.rels' && ! self::partsAreXml($part))) {
                    throw new \DomainException('unreadable');
                }
                $tags += substr_count($part, '<');
                if ($tags > self::MAX_TAGS || ! self::narrow($part)) {
                    throw new \DomainException('too_large_unpacked');
                }
                // Twice the limit leaves room for rows that are only formatted. The reader's own count is the exact one.
                $lines += (int) preg_match_all('/<(?:[\w.-]+:)?row[\s>\/]/', $part);
                if ($lines > 2 * self::MAX_ROWS) {
                    throw new \DomainException('too_many_rows');
                }
            }
        } finally {
            $zip->close();
        }
    }

    /**
     * Whether a part is plain UTF-8 XML: no document type or entity, nothing hidden from this check by another
     * encoding, and no cell beyond column ZZ, since the reader fills a row up to its last cell.
     */
    private static function plain(string $part): bool
    {
        $text = ltrim(str_starts_with($part, "\xEF\xBB\xBF") ? substr($part, 3) : $part);
        if (! str_starts_with($text, '<') || str_contains($text, "\0") || stripos($text, '<!DOCTYPE') !== false || stripos($text, '<!ENTITY') !== false) {
            return false;
        }
        if (preg_match('/^<\?xml[^>]*?encoding\s*=\s*["\']([^"\']*)/i', $text, $found) === 1 && ! in_array(strtolower($found[1]), ['utf-8', 'us-ascii'], true)) {
            return false;
        }

        // 0 is the only answer that says no such cell: false is a pattern that could not be run.
        return preg_match('/<(?:[\w.-]+:)?c\s[^>]*?\br\s*=\s*["\'](?:[^"\'&]{0,20}?[A-Za-z]{3}|[^"\'&]{0,20}&|[^"\']{21})/', $text) === 0;
    }

    /**
     * Whether no cell is beyond column CZ. The reader fills each row up to its last cell, so a small file with one
     * far cell in every row would take all the memory. It reads only the letters of a place, wherever they stand.
     */
    private static function narrow(string $part): bool
    {
        return preg_match('/<(?:[\w.-]+:)?c\s[^>]*?\br\s*=\s*["\'][^"\'A-Za-z]*(?:[D-Zd-z][^"\'A-Za-z]*[A-Za-z]|[A-Za-z][^"\'A-Za-z]*[A-Za-z][^"\'A-Za-z]*[A-Za-z])/', $part) === 0;
    }

    /** Whether every part the workbook points at is one the check above has read. */
    private static function partsAreXml(string $part): bool
    {
        preg_match_all('/\bTarget\s*=\s*(["\'])(.*?)\1/s', $part, $found);
        foreach ($found[2] as $target) {
            if (preg_match('/^[^&]*\.xml$/iD', $target) !== 1) {
                return false;
            }
        }

        return true;
    }

    /** @param list<list<string|int|null>> $rows */
    private static function sheet(array $rows): string
    {
        $xml = '<worksheet xmlns="' . self::MAIN . '"><cols><col min="1" max="1" width="22" customWidth="1"/><col min="2" max="2" width="60" customWidth="1"/><col min="3" max="5" width="20" customWidth="1"/></cols><sheetData>';
        foreach ($rows as $at => $cells) {
            $line = $at + 1;
            $xml .= '<row r="' . $line . '">';
            foreach ($cells as $column => $cell) {
                $place = chr(65 + $column) . $line;
                if (is_int($cell)) {
                    $xml .= '<c r="' . $place . '"><v>' . $cell . '</v></c>';
                } elseif ($cell !== null && $cell !== '') {
                    // The characters XML 1.0 has no place for are taken out, or the workbook would not open.
                    $text = (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', mb_scrub($cell, 'UTF-8'));
                    $xml .= '<c r="' . $place . '" t="inlineStr"><is><t xml:space="preserve">' . htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</t></is></c>';
                }
            }
            $xml .= '</row>';
        }

        return $xml . '</sheetData></worksheet>';
    }
}
