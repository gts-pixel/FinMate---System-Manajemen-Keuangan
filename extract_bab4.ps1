
$word = New-Object -ComObject Word.Application
$doc = $word.Documents.Open('d:\TSAQIF RESOURCE\file kuliah\Semester 3\Pemrograman Web\LAPORAN PRAKTIKUM PEMROGRAMAN WEB III.docx')
$text = $doc.Content.Text
$doc.Close()
$word.Quit()

$startIndex = $text.IndexOf("BAB IV")
if ($startIndex -ge 0) {
    $text.Substring($startIndex)
} else {
    "BAB IV not found"
}
