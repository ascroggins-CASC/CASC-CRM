<?php
declare(strict_types=1);

namespace App\Modules\ValidationLists;

use App\Modules\Applications\ApplicationValidation;

final class ChoiceCsv
{
    public static function read(mixed $upload, mixed $mapping): array
    {
        $path = $upload['tmp_name'] ?? null;
        if (!is_string($path) || ($upload['error'] ?? null) !== UPLOAD_ERR_OK || !is_uploaded_file($path)
            || ($upload['size'] ?? 0) > 750000) {
            throw new ApplicationValidation(['Choose a CSV file under 750 KB.']);
        }
        $stream = fopen($path, 'rb');
        if ($stream === false) { throw new ApplicationValidation(['The CSV file could not be opened.']); }
        try { return self::parse($stream, $mapping); }
        finally { fclose($stream); }
    }

    private static function parse($stream, mixed $mapping): array
    {
        if (fread($stream, 3) !== "\xEF\xBB\xBF") { rewind($stream); }
        $columns = fgetcsv($stream, null, ',', '"', '');
        if ($columns === false || $columns === [null] || count($columns) < 2 || count($columns) > 100) {
            throw new ApplicationValidation(['Start the CSV with a header row and include at least two columns.']);
        }
        $columns = array_map(static fn ($name) => trim((string) $name), $columns);
        foreach ($columns as $column) {
            if (strlen($column) > 200 || !preg_match('//u', $column)) {
                throw new ApplicationValidation(['Use short column headings and save the file as UTF-8 CSV.']);
            }
        }
        if ($mapping === null) {
            $rows = [];
            $number = 1;
            while (count($rows) < 5 && ($sample = fgetcsv($stream, null, ',', '"', '')) !== false) {
                $number++;
                if ($sample === [null]) { continue; }
                if (count($sample) !== count($columns)) {
                    throw new ApplicationValidation(["CSV row $number has a different number of columns than the header."]);
                }
                $rows[] = array_map(static function ($cell): string {
                    $value = (string) $cell;
                    if (!preg_match('/^.{0,160}/us', $value, $match)) {
                        throw new ApplicationValidation(['Save the file as UTF-8 CSV.']);
                    }
                    return $match[0] . ($match[0] === $value ? '' : '…');
                }, $sample);
            }
            if ($rows === []) { throw new ApplicationValidation(['The CSV file has no choices below the header.']); }
            return ['columns' => $columns, 'rows' => $rows];
        }
        try { $selected = is_string($mapping) ? json_decode($mapping, true, 4, JSON_THROW_ON_ERROR) : null; }
        catch (\JsonException) { $selected = null; }
        $codeColumn = $selected['code'] ?? null;
        $labelColumn = $selected['label'] ?? null;
        $descriptionColumn = $selected['description'] ?? null;
        if (!is_int($codeColumn) || !is_int($labelColumn) || !isset($columns[$codeColumn], $columns[$labelColumn])
            || $codeColumn === $labelColumn || ($descriptionColumn !== null
                && (!is_int($descriptionColumn) || !isset($columns[$descriptionColumn])
                    || in_array($descriptionColumn, [$codeColumn, $labelColumn], true)))) {
            throw new ApplicationValidation(['Choose a different CSV column for each mapped field.']);
        }

        $items = [];
        $seen = [];
        $number = 1;
        while (($cells = fgetcsv($stream, null, ',', '"', '')) !== false) {
            $number++;
            if ($cells === [null]) { continue; }
            if (count($cells) !== count($columns)) {
                throw new ApplicationValidation(["CSV row $number has a different number of columns than the header."]);
            }
            $code = trim((string) $cells[$codeColumn]);
            $label = trim((string) $cells[$labelColumn]);
            $description = $descriptionColumn === null ? '' : trim((string) $cells[$descriptionColumn]);
            if (strlen($code) > 160 || !preg_match('/^[A-Za-z0-9][A-Za-z0-9_. -]*$/D', $code)
                || $label === '' || strlen($label) > 160 || strlen($description) > 1000
                || !preg_match('//u', $label . $description)) {
                throw new ApplicationValidation(["CSV row $number needs a valid code and label. Save the file as UTF-8 CSV."]);
            }
            if (isset($seen[strtolower($code)])) { throw new ApplicationValidation(["CSV row $number repeats the choice code \"$code\"."]); }
            if (count($items) === DemoValidationLists::choiceLimit([])) {
                throw new ApplicationValidation(['A custom validation list supports up to 500 choices.']);
            }
            $seen[strtolower($code)] = true;
            $items[] = compact('code', 'label', 'description') + ['active' => true];
        }
        if ($items === []) { throw new ApplicationValidation(['The CSV file has no choices below the header.']); }
        return ['items' => $items];
    }
}
