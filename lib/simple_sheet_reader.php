<?php

if (!function_exists('read_roster_rows')) {

    function read_roster_rows(string $tmpPath, string $originalName): array {
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        if ($ext === 'csv') {
            return read_roster_rows_csv($tmpPath);
        }

        if ($ext === 'xlsx') {
            return read_roster_rows_xlsx($tmpPath);
        }

        throw new RuntimeException('Unsupported file type. Please upload a .xlsx or .csv file.');
    }

    function read_roster_rows_csv(string $path): array {
        $handle = fopen($path, 'r');
        if ($handle === false) {
            throw new RuntimeException('Could not open that file. Please try again.');
        }

        $bom = fread($handle, 3);
        if ($bom !== "\xEF\xBB\xBF") {
            rewind($handle);
        }

        $rows = [];
        while (($data = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
            $rows[] = array_map(fn($v) => trim((string)$v), $data);
        }
        fclose($handle);

        return $rows;
    }

    function read_roster_rows_xlsx(string $path): array {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('Server is missing the PHP zip extension needed to read .xlsx files. Please upload a .csv file instead.');
        }

        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('That .xlsx file could not be opened. It may be corrupted — try re-saving it and uploading again.');
        }

        $sharedStrings = [];
        $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($sharedXml !== false) {
            $sharedStrings = parse_shared_strings($sharedXml);
        }

        $sheetPath = 'xl/worksheets/sheet1.xml';
        $workbookXml = $zip->getFromName('xl/workbook.xml');
        $relsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if ($workbookXml !== false && $relsXml !== false) {
            $resolved = resolve_first_sheet_path($workbookXml, $relsXml);
            if ($resolved !== null) {
                $sheetPath = $resolved;
            }
        }

        $sheetXml = $zip->getFromName($sheetPath);
        if ($sheetXml === false) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if ($name !== false && preg_match('#^xl/worksheets/sheet\d+\.xml$#', $name)) {
                    $sheetXml = $zip->getFromName($name);
                    break;
                }
            }
        }
        $zip->close();

        if ($sheetXml === false || $sheetXml === null) {
            throw new RuntimeException('Could not find any worksheet data inside that .xlsx file.');
        }

        return parse_sheet_rows($sheetXml, $sharedStrings);
    }

    function parse_shared_strings(string $xml): array {
        $prev = libxml_use_internal_errors(true);
        $sx = simplexml_load_string($xml);
        libxml_use_internal_errors($prev);
        if ($sx === false) return [];

        $strings = [];
        foreach ($sx->si as $si) {
            if (isset($si->t)) {
                $strings[] = (string)$si->t;
            } else {
                $text = '';
                foreach ($si->r as $run) {
                    $text .= (string)$run->t;
                }
                $strings[] = $text;
            }
        }
        return $strings;
    }

    function resolve_first_sheet_path(string $workbookXml, string $relsXml): ?string {
        $prev = libxml_use_internal_errors(true);
        $wb = simplexml_load_string($workbookXml);
        $rels = simplexml_load_string($relsXml);
        libxml_use_internal_errors($prev);
        if ($wb === false || $rels === false) return null;

        $wbNs = $wb->getNamespaces(true);
        $rNs = $wbNs['r'] ?? 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

        $firstSheet = $wb->sheets->sheet[0] ?? null;
        if ($firstSheet === null) return null;

        $rId = (string)$firstSheet->attributes($rNs)['id'];
        if ($rId === '') return null;

        foreach ($rels->Relationship as $rel) {
            if ((string)$rel['Id'] === $rId) {
                $target = ltrim((string)$rel['Target'], '/');
                if (strpos($target, 'worksheets/') === false) {
                    $target = 'worksheets/' . basename($target);
                }
                return 'xl/' . $target;
            }
        }
        return null;
    }

    function parse_sheet_rows(string $xml, array $sharedStrings): array {
        $prev = libxml_use_internal_errors(true);
        $sx = simplexml_load_string($xml);
        libxml_use_internal_errors($prev);
        if ($sx === false || !isset($sx->sheetData->row)) return [];

        $rows = [];
        foreach ($sx->sheetData->row as $rowXml) {
            $cells = [];
            foreach ($rowXml->c as $cellXml) {
                $ref = (string)$cellXml['r'];
                preg_match('/^([A-Z]+)\d+$/', $ref, $m);
                $col = $m[1] ?? null;

                $type = (string)$cellXml['t'];
                $raw = isset($cellXml->v) ? (string)$cellXml->v : '';

                if ($type === 's') {
                    $value = $sharedStrings[(int)$raw] ?? '';
                } elseif ($type === 'inlineStr') {
                    $value = (string)($cellXml->is->t ?? '');
                } else {
                    $value = $raw;
                }

                if ($col !== null) {
                    $cells[$col] = $value;
                } else {
                    $cells[] = $value;
                }
            }

            if (!$cells) {
                $rows[] = [];
                continue;
            }

            $colKeys = array_keys($cells);
            $isLettered = $colKeys !== array_keys($colKeys);
            if ($isLettered) {
                $maxCol = 0;
                foreach ($colKeys as $letters) {
                    $maxCol = max($maxCol, column_letters_to_index($letters));
                }
                $ordered = array_fill(0, $maxCol + 1, '');
                foreach ($cells as $letters => $value) {
                    $ordered[column_letters_to_index($letters)] = $value;
                }
                $rows[] = $ordered;
            } else {
                $rows[] = array_values($cells);
            }
        }

        return $rows;
    }

    function column_letters_to_index(string $letters): int {
        $index = 0;
        foreach (str_split($letters) as $char) {
            $index = $index * 26 + (ord($char) - ord('A') + 1);
        }
        return $index - 1;
    }

}
