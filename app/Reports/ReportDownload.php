<?php

namespace App\Reports;

use Dompdf\Dompdf;
use Dompdf\Options;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportDownload
{
    public function pdf(string $filename, array $report, array $details, iterable $rows, array $totals = []): Response
    {
        $options = new Options([
            'defaultFont' => 'DejaVu Sans',
            'isRemoteEnabled' => false,
            'isPhpEnabled' => false,
            'isJavascriptEnabled' => false,
        ]);
        $pdf = new Dompdf($options);
        $pdf->setPaper('a4', 'landscape');
        $pdf->loadHtml(view('admin.reports-pdf', compact('report', 'details', 'rows', 'totals'))->render(), 'UTF-8');
        $pdf->render();
        $canvas = $pdf->getCanvas();
        $canvas->page_text(700, 570, 'Page {PAGE_NUM} of {PAGE_COUNT}', $pdf->getFontMetrics()->getFont('DejaVu Sans'), 8, [0.25, 0.33, 0.37]);

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function xlsx(string $filename, array $report, array $details, iterable $rows, array $totals = []): StreamedResponse
    {
        $workbook = new Spreadsheet();
        $workbook->getProperties()->setCreator('Al Monal')->setTitle($report['title']);
        $sheet = $workbook->getActiveSheet();
        $sheet->setTitle($report['title']);
        $lastColumn = Coordinate::stringFromColumnIndex(count($report['columns']));
        $sheet->mergeCells("A1:{$lastColumn}1")->setCellValue('A1', 'AL MONAL  /  '.$report['title']);
        $sheet->getRowDimension(1)->setRowHeight(30);
        $sheet->getStyle("A1:{$lastColumn}1")->applyFromArray([
            'font' => ['bold' => true, 'size' => 17, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '173A34']],
        ]);

        $line = 2;
        foreach ($details as $label => $value) {
            $sheet->mergeCells("A{$line}:{$lastColumn}{$line}")
                ->setCellValueExplicit("A{$line}", $label.' · '.$value, DataType::TYPE_STRING);
            $line++;
        }
        $sheet->mergeCells("A{$line}:{$lastColumn}{$line}")->setCellValue("A{$line}", $report['basis']);
        $sheet->getStyle("A{$line}")->getAlignment()->setWrapText(true);
        $sheet->getRowDimension($line)->setRowHeight(32);

        $headerRow = $line + 2;
        $sheet->fromArray($report['columns'], null, "A{$headerRow}");
        $sheet->getStyle("A{$headerRow}:{$lastColumn}{$headerRow}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '146557']],
        ]);
        $sheet->getRowDimension($headerRow)->setRowHeight(22);
        $sheet->freezePane('A'.($headerRow + 1));

        $widths = array_map(fn ($label) => max(12, mb_strlen($label) + 4), $report['columns']);
        $line = $headerRow;
        foreach ($rows as $row) {
            $line++;
            foreach ($row as $index => $value) {
                $column = Coordinate::stringFromColumnIndex($index + 1);
                $numeric = is_int($value) || is_float($value);
                $sheet->setCellValueExplicit($column.$line, $numeric ? $value : (string) $value, $numeric ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
                $widths[$index] = max($widths[$index], min(38, mb_strlen((string) $value) + 3));
            }
        }

        foreach ($widths as $index => $width) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index + 1))->setWidth($width);
        }
        foreach ($report['numeric'] as $index) {
            $column = Coordinate::stringFromColumnIndex($index + 1);
            $sheet->getStyle($column.$headerRow)->getAlignment()->setHorizontal('right');
        }
        if ($line > $headerRow) {
            $sheet->setAutoFilter("A{$headerRow}:{$lastColumn}{$line}");
            foreach ($report['money'] as $index) {
                $column = Coordinate::stringFromColumnIndex($index + 1);
                $sheet->getStyle($column.($headerRow + 1).':'.$column.$line)->getNumberFormat()->setFormatCode('#,##0.00');
            }
        } else {
            $sheet->setCellValue('A'.($headerRow + 1), 'No records match the selected filters.');
        }

        if ($totals !== []) {
            $line += 2;
            foreach ($totals as $total) {
                $sheet->fromArray(['Period total', ...$total], null, 'A'.$line, true);
                $sheet->getStyle("A{$line}:{$lastColumn}{$line}")->applyFromArray([
                    'font' => ['bold' => true],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E6F2EE']],
                ]);
                $sheet->getStyle("D{$line}:F{$line}")->getNumberFormat()->setFormatCode('#,##0.00');
                $line++;
            }
        }

        return response()->streamDownload(function () use ($workbook) {
            try {
                (new Xlsx($workbook))->save('php://output');
            } finally {
                $workbook->disconnectWorksheets();
            }
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
