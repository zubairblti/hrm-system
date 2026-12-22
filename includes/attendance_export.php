<?php

/** Shared presentation rules for the attendance page and Excel download. */
function attendance_day_presentation(array $row, ?array $holiday, ?array $leave, bool $sandwich, bool $working, bool $past): array
{
    $hasEnd = !empty($row['end_time']);
    $short = $hasEnd && (float) $row['worked_hours'] < 9;
    $absent = !$leave && !$hasEnd && $working && $past;
    $rowClass = $holiday ? 'table-success' : (($leave || $sandwich || $absent || $short) ? 'table-danger' : (!$working ? 'table-light' : ''));

    if ($holiday) {
        $status = 'National Holiday';
        $tone = 'success';
    } elseif ($leave) {
        $status = $leave['leave_type'] . ' Leave' . ($leave['leave_type'] === 'Unpaid' ? ' - Unpaid' : '');
        $tone = 'danger';
    } elseif ($sandwich) {
        $status = 'Sandwich Leave - Unpaid';
        $tone = 'danger';
    } elseif (!$working) {
        $status = 'Off Day';
        $tone = 'soft';
    } elseif ($absent) {
        $status = 'Unpaid Leave';
        $tone = 'danger';
    } elseif ($short) {
        $status = 'Less than 9 hours';
        $tone = 'danger';
    } elseif ($hasEnd) {
        $status = 'Complete';
        $tone = 'success';
    } else {
        $status = 'Pending';
        $tone = 'soft';
    }

    return ['row_class' => $rowClass, 'status' => $status, 'tone' => $tone];
}

function attendance_excel_xml(string $value): string
{
    $value = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value) ?? '';
    return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

/** Small, uncompressed ZIP package; works without an optional PHP ZIP extension. */
function attendance_excel_zip(array $files): string
{
    $archive = '';
    $directory = '';
    foreach ($files as $name => $content) {
        $offset = strlen($archive);
        $size = strlen($content);
        $crc = crc32($content);
        $archive .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 0, 0, 33, $crc, $size, $size, strlen($name), 0) . $name . $content;
        $directory .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 0, 0, 33, $crc, $size, $size, strlen($name), 0, 0, 0, 0, 0, $offset) . $name;
    }
    return $archive . $directory . pack('VvvvvVVv', 0x06054b50, 0, 0, count($files), count($files), strlen($directory), strlen($archive), 0);
}

function attendance_excel_workbook(array $employee, string $monthStart, string $hours, array $days): string
{
    $sheetRows = '';
    $rowNumber = 0;
    $addRow = function (array $values, array $styles = [], int $height = 30) use (&$sheetRows, &$rowNumber): void {
        $rowNumber++;
        $sheetRows .= '<row r="' . $rowNumber . '" ht="' . $height . '" customHeight="1">';
        foreach (array_values($values) as $index => $value) {
            // Inline strings keep employee-supplied text literal, including leading =, +, - and @.
            $sheetRows .= '<c r="' . chr(65 + $index) . $rowNumber . '" s="' . ($styles[$index] ?? 0) . '" t="inlineStr"><is><t xml:space="preserve">' . attendance_excel_xml((string) $value) . '</t></is></c>';
        }
        $sheetRows .= '</row>';
    };
    $addRow(['Daily Attendance Sheet'], [1]);
    $addRow([$employee['full_name'] . ' (' . $employee['employee_code'] . ') - ' . date('F Y', strtotime($monthStart))]);
    $addRow(['Actual Working Hours: ' . $hours]);
    $addRow(['Date', 'Start', 'Break Start', 'Break End', 'End', 'Hours', 'Status', 'Location'], array_fill(0, 8, 1));
    foreach ($days as $day) {
        $row = $day['row'];
        $presentation = $day['presentation'];
        $rowStyle = ['table-success' => 2, 'table-danger' => 3, 'table-light' => 4][$presentation['row_class']] ?? 0;
        $styles = array_fill(0, 8, $rowStyle);
        $styles[6] = ['success' => 5, 'danger' => 6, 'soft' => 7][$presentation['tone']];
        $dateLabel = date('d M Y', strtotime($day['date'])) . "\n" . date('l', strtotime($day['date']));
        if ($day['holiday']) {
            $dateLabel .= "\n" . $day['holiday']['title'];
        }
        $values = [$dateLabel];
        foreach (['start_time', 'break_start_time', 'break_end_time', 'end_time'] as $key) {
            $values[] = !empty($row[$key]) ? substr($row[$key], 0, 5) : '-';
        }
        $location = $row['stamp_ip'] ?? '-';
        if (!empty($row['stamp_latitude']) && !empty($row['stamp_longitude'])) {
            $location .= "\n" . $row['stamp_latitude'] . ', ' . $row['stamp_longitude'];
        }
        $values[] = attendance_hours_label((float) $row['worked_hours']);
        $values[] = $presentation['status'];
        $values[] = $location;
        $addRow($values, $styles, $day['holiday'] ? 60 : 42);
    }
    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    $fills = '<fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>';
    foreach (['E9ECEF', 'D1E7DD', 'F8D7DA', 'F8F9FA', '198754', 'DC3545', 'EEF2F7'] as $color) {
        $fills .= '<fill><patternFill patternType="solid"><fgColor rgb="FF' . $color . '"/><bgColor indexed="64"/></patternFill></fill>';
    }
    $formats = '';
    foreach ([[0, 0], [1, 2], [0, 3], [0, 4], [0, 5], [2, 6], [2, 7], [3, 8]] as $format) {
        $formats .= '<xf numFmtId="0" fontId="' . $format[0] . '" fillId="' . $format[1] . '" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>';
    }
    return attendance_excel_zip([
        '[Content_Types].xml' => $xml . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
        '_rels/.rels' => $xml . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
        'xl/workbook.xml' => $xml . '<workbook xmlns="' . $ns . '" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Attendance" sheetId="1" r:id="rId1"/></sheets></workbook>',
        'xl/_rels/workbook.xml.rels' => $xml . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
        'xl/styles.xml' => $xml . '<styleSheet xmlns="' . $ns . '"><fonts count="4"><font><sz val="11"/><name val="Calibri"/><color rgb="FF000000"/></font><font><b/><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/><color rgb="FFFFFFFF"/></font><font><sz val="11"/><name val="Calibri"/><color rgb="FF38465A"/></font></fonts><fills count="9">' . $fills . '</fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="8">' . $formats . '</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>',
        'xl/worksheets/sheet1.xml' => $xml . '<worksheet xmlns="' . $ns . '"><dimension ref="A1:H' . $rowNumber . '"/><sheetViews><sheetView workbookViewId="0"><pane ySplit="4" topLeftCell="A5" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols><col min="1" max="1" width="28" customWidth="1"/><col min="2" max="6" width="15" customWidth="1"/><col min="7" max="7" width="30" customWidth="1"/><col min="8" max="8" width="34" customWidth="1"/></cols><sheetData>' . $sheetRows . '</sheetData><autoFilter ref="A4:H' . $rowNumber . '"/><mergeCells count="3"><mergeCell ref="A1:H1"/><mergeCell ref="A2:H2"/><mergeCell ref="A3:H3"/></mergeCells></worksheet>',
    ]);
}

/** Export several employees as separate worksheets in one workbook. */
function attendance_excel_workbook_multi(array $sheets): string
{
    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    $files = [];
    $sheetLinks = '';
    $rels = '';
    $contentSheets = '';
    foreach ($sheets as $index => $sheet) {
        $number = $index + 1;
        $name = preg_replace('/[\\[\\]:*?\\/\\\\]/', '', (string) $sheet['name']) ?: 'Employee ' . $number;
        $name = substr($name, 0, 31);
        $rows = '';
        $rowNumber = 0;
        $add = function (array $values, array $styles = []) use (&$rows, &$rowNumber): void {
            $rowNumber++;
            $rows .= '<row r="' . $rowNumber . '" ht="30" customHeight="1">';
            foreach (array_values($values) as $column => $value) {
                $cell = chr(65 + $column) . $rowNumber;
                $style = isset($styles[$column]) ? ' s="' . (int) $styles[$column] . '"' : '';
                $rows .= '<c r="' . $cell . '"' . $style . ' t="inlineStr"><is><t xml:space="preserve">' . attendance_excel_xml((string) $value) . '</t></is></c>';
            }
            $rows .= '</row>';
        };
        $add(['Daily Attendance Sheet'], [1]);
        $add([$sheet['employee']['full_name'] . ' (' . $sheet['employee']['employee_code'] . ') - ' . date('F Y', strtotime($sheet['monthStart']))]);
        $add(['Actual Working Hours: ' . $sheet['hours']]);
        $add(['Date', 'Start', 'Break Start', 'Break End', 'End', 'Hours', 'Status', 'Location'], array_fill(0, 8, 1));
        foreach ($sheet['days'] as $day) {
            $row = $day['row'];
            $rowStyle = in_array($day['status'], ['Unpaid Leave', 'Less than 9 hours'], true) ? 3 : ($day['status'] === 'National Holiday' ? 2 : ($day['status'] === 'Off Day' ? 4 : 0));
            $styles = array_fill(0, 8, $rowStyle);
            $styles[6] = in_array($day['status'], ['Unpaid Leave', 'Less than 9 hours'], true) ? 6 : ($day['status'] === 'National Holiday' ? 5 : ($day['status'] === 'Off Day' ? 7 : 0));
            $add([
                date('d M Y', strtotime($day['date'])) . "\n" . date('l', strtotime($day['date'])),
                !empty($row['start_time']) ? substr($row['start_time'], 0, 5) : '-',
                !empty($row['break_start_time']) ? substr($row['break_start_time'], 0, 5) : '-',
                !empty($row['break_end_time']) ? substr($row['break_end_time'], 0, 5) : '-',
                !empty($row['end_time']) ? substr($row['end_time'], 0, 5) : '-',
                attendance_hours_label((float) ($row['worked_hours'] ?? 0)),
                $day['status'],
                $row['stamp_ip'] ?? '-',
            ], $styles);
        }
        $files['xl/worksheets/sheet' . $number . '.xml'] = $xml . '<worksheet xmlns="' . $ns . '"><sheetViews><sheetView workbookViewId="0"><pane ySplit="4" topLeftCell="A5" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols><col min="1" max="1" width="28" customWidth="1"/><col min="2" max="6" width="15" customWidth="1"/><col min="7" max="7" width="30" customWidth="1"/><col min="8" max="8" width="34" customWidth="1"/></cols><sheetData>' . $rows . '</sheetData><autoFilter ref="A4:H' . $rowNumber . '"/><mergeCells count="3"><mergeCell ref="A1:H1"/><mergeCell ref="A2:H2"/><mergeCell ref="A3:H3"/></mergeCells></worksheet>';
        $sheetLinks .= '<sheet name="' . attendance_excel_xml($name) . '" sheetId="' . $number . '" r:id="rId' . $number . '"/>';
        $rels .= '<Relationship Id="rId' . $number . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $number . '.xml"/>';
        $contentSheets .= '<Override PartName="/xl/worksheets/sheet' . $number . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
    }
    $styleRel = count($sheets) + 1;
    $files['[Content_Types].xml'] = $xml . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>' . $contentSheets . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>';
    $files['_rels/.rels'] = $xml . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>';
    $files['xl/workbook.xml'] = $xml . '<workbook xmlns="' . $ns . '" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>' . $sheetLinks . '</sheets></workbook>';
    $files['xl/_rels/workbook.xml.rels'] = $xml . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels . '<Relationship Id="rId' . $styleRel . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';
    $fills = '<fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>';
    foreach (['E9ECEF', 'D1E7DD', 'F8D7DA', 'F8F9FA', '198754', 'DC3545', 'EEF2F7'] as $color) {
        $fills .= '<fill><patternFill patternType="solid"><fgColor rgb="FF' . $color . '"/><bgColor indexed="64"/></patternFill></fill>';
    }
    $formats = '';
    foreach ([[0, 0], [1, 2], [0, 3], [0, 4], [0, 5], [2, 6], [2, 7], [3, 8]] as $format) {
        $formats .= '<xf numFmtId="0" fontId="' . $format[0] . '" fillId="' . $format[1] . '" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>';
    }
    $files['xl/styles.xml'] = $xml . '<styleSheet xmlns="' . $ns . '"><fonts count="4"><font><sz val="11"/><name val="Calibri"/><color rgb="FF000000"/></font><font><b/><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/><color rgb="FFFFFFFF"/></font><font><sz val="11"/><name val="Calibri"/><color rgb="FF38465A"/></font></fonts><fills count="9">' . $fills . '</fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="8">' . $formats . '</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    return attendance_excel_zip($files);
}
