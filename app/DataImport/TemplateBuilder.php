<?php

namespace App\DataImport;

use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Blank templates. The data sheet has only the header row: example values live on the
 * Instructions sheet so a sample patient can never be imported by mistake.
 */
class TemplateBuilder
{
    public function csv(ImportType $t): string
    {
        $fh = fopen('php://temp', 'r+');
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, array_keys($t->columns()), ',', '"', '');
        rewind($fh);
        $out = stream_get_contents($fh);
        fclose($fh);
        return $out;
    }

    /** Writes the workbook to a temporary file and returns its path. */
    public function xlsx(ImportType $t): string
    {
        $path = tempnam(sys_get_temp_dir(), 'ttmed-tpl-') . '.xlsx';
        $opts = new Options();
        $opts->setColumnWidth(24, ...range(1, max(4, count($t->columns()))));
        $w = new Writer($opts);
        $w->openToFile($path);

        $head = (new Style())->setFontBold()->setFontColor('FFFFFF')->setBackgroundColor('1E40AF');
        $req = (new Style())->setFontBold()->setFontColor('FFFFFF')->setBackgroundColor('B91C1C');
        $cells = [];
        foreach ($t->columns() as $key => [, $required]) {
            $cells[] = \OpenSpout\Common\Entity\Cell::fromValue($key, $required ? $req : $head);
        }
        $w->getCurrentSheet()->setName('Data');
        $w->addRow(new Row($cells));

        $w->addNewSheetAndMakeItCurrent()->setName('Instructions');
        $bold = (new Style())->setFontBold();
        $w->addRow(Row::fromValues(['TTMed import template: ' . $t->label()], $bold));
        $w->addRow(Row::fromValues([$t->description()]));
        $w->addRow(Row::fromValues(['Fill in the Data sheet, one row per record. Red headers are required. Do not rename the headers. Leave a cell blank if you do not have the value.']));
        $w->addRow(Row::fromValues(['Nothing already in TTMed is changed: duplicates are skipped, and anything unclear is shown to you to decide before it is imported.']));
        foreach ($t->requiredAny() as $g) $w->addRow(Row::fromValues([$g['message']]));
        $w->addRow(Row::fromValues(['']));
        $w->addRow(Row::fromValues(['Column', 'Required', 'What to enter', 'Example'], $bold));
        foreach ($t->columns() as $key => [$label, $required, $hint, $example]) {
            $w->addRow(Row::fromValues([$key, $required ? 'Required' : '', trim($label . ($hint ? '. ' . $hint : '')), $example]));
        }
        $w->close();
        return $path;
    }
}
