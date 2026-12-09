
$word = New-Object -ComObject Word.Application
$doc = $word.Documents.Open('d:\TSAQIF RESOURCE\file kuliah\Semester 3\Pemrograman Web\LAPORAN PRAKTIKUM PEMROGRAMAN WEB III.docx')
$found = $false
foreach ($p in $doc.Paragraphs) {
    $t = $p.Range.Text.Trim()
    if ($t -like "*BAB IV*") { $found = $true }
    if ($found) { $t }
}
$doc.Close()
$word.Quit()
