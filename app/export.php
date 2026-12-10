<?php
// Минимальный ZIP без сторонних библиотек: записи без сжатия.
function zip_files(array $files): string {
 $body=''; $directory=''; $offset=0;
 foreach($files as $name=>$data) {
  $crc=crc32($data); $size=strlen($data); $len=strlen($name);
  $local=pack('VvvvvvVVVvv',0x04034b50,20,0,0,0,33,$crc,$size,$size,$len,0).$name.$data;
  $directory.=pack('VvvvvvvVVVvvvvvVV',0x02014b50,20,20,0,0,0,33,$crc,$size,$size,$len,0,0,0,0,0,$offset).$name;
  $body.=$local;
  $offset+=strlen($local);
 }
 return $body.$directory.pack('VvvvvVVv',0x06054b50,0,0,count($files),count($files),strlen($directory),strlen($body),0);
}
function xml_text(string $s): string {
 return htmlspecialchars(preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u','',$s)??'',ENT_XML1|ENT_QUOTES,'UTF-8');
}
function xlsx_column(int $index): string {
 if ($index < 0 || $index >= 16384) throw new DomainException('Недопустимый номер столбца XLSX.');
 $label='';
 for ($n=$index+1; $n>0; $n=intdiv($n-1,26)) {
  $label=chr(65+($n-1)%26).$label;
 }
 return $label;
}
function make_xlsx(array $data): string {
 $sheet='<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
 foreach($data as $index=>$row) {
  $sheet.='<row r="'.($index+1).'">';
  foreach(array_values($row) as $col=>$v) {
   $ref=xlsx_column($col).($index+1);
   $sheet.='<c r="'.$ref.'" t="inlineStr"><is><t xml:space="preserve">'.xml_text((string)$v).'</t></is></c>';
  }
  $sheet.='</row>';
 }
 $sheet.='</sheetData></worksheet>';
 return zip_files([
 '[Content_Types].xml'=>'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>',
 '_rels/.rels'=>'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
 'xl/workbook.xml'=>'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Отчет" sheetId="1" r:id="rId1"/></sheets></workbook>',
 'xl/_rels/workbook.xml.rels'=>'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>',
 'xl/worksheets/sheet1.xml'=>$sheet,
 ]);
}
function make_docx(array $data): string {
 $document='<?xml version="1.0" encoding="UTF-8"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>';
 $document.='<w:p><w:r><w:rPr><w:b/><w:sz w:val="32"/></w:rPr><w:t>Отчет об учебной работе</w:t></w:r></w:p>';
 $document.='<w:tbl><w:tblPr><w:tblW w:w="0" w:type="auto"/><w:tblBorders><w:top w:val="single" w:sz="4"/><w:left w:val="single" w:sz="4"/><w:bottom w:val="single" w:sz="4"/><w:right w:val="single" w:sz="4"/><w:insideH w:val="single" w:sz="4"/><w:insideV w:val="single" w:sz="4"/></w:tblBorders></w:tblPr>';
 $document.='<w:tblGrid>';
 foreach(($data[0]??[]) as $column) $document.='<w:gridCol w:w="2250"/>';
 $document.='</w:tblGrid>';
 foreach($data as $index=>$row) {
  $document.='<w:tr>';
  foreach($row as $value) {
   $document.='<w:tc><w:p><w:r>'.($index===0?'<w:rPr><w:b/></w:rPr>':'').'<w:t xml:space="preserve">'.xml_text((string)$value).'</w:t></w:r></w:p></w:tc>';
  }
  $document.='</w:tr>';
 }
 $document.='</w:tbl><w:sectPr><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1440" w:right="1440" w:bottom="1440" w:left="1440"/></w:sectPr></w:body></w:document>';
 return zip_files([
  '[Content_Types].xml'=>'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>',
  '_rels/.rels'=>'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>',
  'word/document.xml'=>$document,
 ]);
}
