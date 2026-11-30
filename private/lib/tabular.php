<?php
declare(strict_types=1);
// עזרים לקבצי טבלאות: ייצוא Excel לכל ייצוא CSV באתר (הוספת fmt=xlsx לכתובת), וקריאת Excel או CSV להעלאות.

/** כשמבקשים fmt=xlsx: כל פלט CSV של הדף מומר לקובץ Excel. כך לכל ייצוא CSV יש גם Excel בלי לשכפל קוד. */
function xlsx_export_hook(): void {
  if (($_GET['fmt'] ?? '') !== 'xlsx' || PHP_SAPI === 'cli') return;
  ob_start(function (string $buf) {
    $isCsv = false; $fname = 'export'; foreach (headers_list() as $h) {
      if (stripos($h, 'content-type: text/csv') === 0) $isCsv = true;
      if (preg_match('/filename="?([^";]+?)(\.csv)?"?\s*$/i', $h, $m)) $fname = $m[1];
    }
    if (!$isCsv) return $buf;
    $rows = tabular_csv_rows($buf);
    $w = []; foreach ($rows as $r) foreach ($r as $i => $v) $w[$i] = max($w[$i] ?? 8, min(60, mb_strlen((string)$v) + 2));
    ksort($w); $x = xlsx_build($rows, array_values($w), [0], 'נתונים');
    if ($x === null) return $buf;
    header_remove('Content-Type'); header_remove('Content-Disposition');
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'); header('Content-Disposition: attachment; filename="' . $fname . '.xlsx"'); header('Content-Length: ' . strlen($x));
    return $x;
  });
}

/** טקסט CSV (UTF-8) למערך שורות, עם המרת מספרים פשוטים למספרים (בלי אפסים מובילים, כדי לא לפגוע בטלפונים ובמזהים). */
function tabular_csv_rows(string $csv): array {
  $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv); $fh = fopen('php://memory', 'r+'); fwrite($fh, $csv); rewind($fh);
  $first = (string)strtok($csv, "\n"); $delim = substr_count($first, ';') > substr_count($first, ',') ? ';' : (substr_count($first, "\t") > substr_count($first, ',') ? "\t" : ',');
  $rows = []; while (($r = fgetcsv($fh, 0, $delim, '"', '')) !== false) {
    foreach ($r as $i => $v) { $v = (string)$v; if (preg_match('/^\'[=+\-@]/', $v)) $v = substr($v, 1);
      $r[$i] = (preg_match('/^-?(0|[1-9]\d{0,8})(\.\d{1,2})?$/', $v) && strlen($v) < 12) ? ($v + 0) : $v; }
    $rows[] = $r;
  } fclose($fh); return $rows;
}

/** תוכן קובץ שהועלה כטקסט CSV: קובץ Excel (xlsx) מומר ל-CSV, כל קובץ אחר מוחזר כמות שהוא. */
function upload_csv_text(string $path, string $name): string {
  $raw = (string)file_get_contents($path);
  if (!preg_match('/\.xlsx$/i', $name) && strncmp($raw, "PK\x03\x04", 4) !== 0) return $raw;
  $rows = xlsx_rows($path); $fh = fopen('php://memory', 'r+');
  foreach ($rows as $r) fputcsv($fh, array_map(fn($v) => is_float($v) && floor($v) == $v ? (string)(int)$v : (string)$v, $r), ',', '"', '');
  rewind($fh); $out = stream_get_contents($fh); fclose($fh); return "\xEF\xBB\xBF" . $out;
}
