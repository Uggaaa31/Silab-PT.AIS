<?php
// ============================================================
//  exports/sertifikat_pdf.php
//  Generate PDF Sertifikat Hasil Uji (Report of Analysis)
//  Format resmi sesuai ROA_000552025.docx -> Direct Download
// ============================================================
session_start();
require_once __DIR__ . '/../config/db.php';
cekLogin();
require_once __DIR__ . '/../vendor/autoload.php';

$sampelId    = (int)($_GET['sampel_id'] ?? 0);
$qcId        = (int)($_GET['qc_id']     ?? 0);
$klienFilter = trim($_GET['klien']      ?? '');
$recFilter   = trim($_GET['rec']        ?? '');

// Jika qc_id dikirim, resolve sampel_id dari qc_sampel
if ($qcId > 0 && $sampelId === 0) {
    $stQ = $pdo->prepare("SELECT sampel_id FROM qc_sampel WHERE id = ?");
    $stQ->execute([$qcId]);
    $rowQ = $stQ->fetch();
    if ($rowQ) {
        $sampelId = (int)$rowQ['sampel_id'];
    }
}

// ── Ambil info sampel / batch / klien ────────────────────────
$sampelInfo = null;
$batchInfo  = null;
$hasilList  = [];
$qcList     = [];

if ($sampelId > 0) {
    $stS = $pdo->prepare("
        SELECT s.*, rec.nomor_penerimaan, rec.tanggal_terima
        FROM sampel s
        LEFT JOIN penerimaan_sampel rec ON s.penerimaan_id = rec.id
        WHERE s.id = ?
    ");
    $stS->execute([$sampelId]);
    $sampelInfo = $stS->fetch();

    if ($sampelInfo) {
        $klienFilter = $sampelInfo['klien'] ?? '';
        $recFilter   = $sampelInfo['nomor_penerimaan'] ?? '';
    }

    $stH = $pdo->prepare("
        SELECT h.kode_uji, s.kode_sampel, s.jenis_material,
               s.klien, s.metode_uji, s.tanggal_masuk,
               h.parameter, h.nilai, h.satuan,
               h.batas_min, h.batas_maks, h.metode,
               p.nama AS analis, h.tanggal_uji, h.kesimpulan
        FROM hasil_uji h
        JOIN sampel s ON h.sampel_id = s.id
        LEFT JOIN pengguna p ON h.analis_id = p.id
        WHERE h.sampel_id = ?
        ORDER BY h.parameter
    ");
    $stH->execute([$sampelId]);
    $hasilList = $stH->fetchAll();

    $stQc = $pdo->prepare("
        SELECT q.*, s.kode_sampel, s.jenis_material, s.klien,
               w.nomor_wo, r.nama AS nama_reviewer
        FROM qc_sampel q
        JOIN sampel s ON q.sampel_id = s.id
        LEFT JOIN preparasi_sampel pr ON q.preparasi_id = pr.id
        LEFT JOIN work_order w ON pr.work_order_id = w.id
        LEFT JOIN pengguna r ON q.reviewer_id = r.id
        WHERE q.sampel_id = ?
          AND NOT (q.tipe_qc = 'standar' AND q.nilai_qc IS NULL AND q.preparasi_id IS NULL)
        ORDER BY q.tanggal_uji DESC, q.id DESC
    ");
    $stQc->execute([$sampelId]);
    $qcList = $stQc->fetchAll();
} elseif ($klienFilter !== '' || $recFilter !== '') {
    if ($recFilter !== '' && $klienFilter === '') {
        $stK = $pdo->prepare("SELECT klien FROM penerimaan_sampel WHERE nomor_penerimaan = ?");
        $stK->execute([$recFilter]);
        $rK = $stK->fetch();
        if ($rK) $klienFilter = $rK['klien'];
    }

    if ($recFilter !== '') {
        $stBI = $pdo->prepare("SELECT * FROM penerimaan_sampel WHERE nomor_penerimaan = ?");
        $stBI->execute([$recFilter]);
        $batchInfo = $stBI->fetch();

        $stH = $pdo->prepare("
            SELECT h.kode_uji, s.kode_sampel, s.jenis_material,
                   s.klien, s.metode_uji, s.tanggal_masuk,
                   h.parameter, h.nilai, h.satuan,
                   h.batas_min, h.batas_maks, h.metode,
                   p.nama AS analis, h.tanggal_uji, h.kesimpulan
            FROM hasil_uji h
            JOIN sampel s ON h.sampel_id = s.id
            JOIN penerimaan_sampel rec ON s.penerimaan_id = rec.id
            LEFT JOIN pengguna p ON h.analis_id = p.id
            WHERE rec.nomor_penerimaan = ?
            ORDER BY s.kode_sampel, h.parameter
        ");
        $stH->execute([$recFilter]);
        $hasilList = $stH->fetchAll();

        $stQc = $pdo->prepare("
            SELECT q.*, s.kode_sampel, s.jenis_material, s.klien,
                   w.nomor_wo, r.nama AS nama_reviewer
            FROM qc_sampel q
            JOIN sampel s ON q.sampel_id = s.id
            JOIN penerimaan_sampel rec ON s.penerimaan_id = rec.id
            LEFT JOIN preparasi_sampel pr ON q.preparasi_id = pr.id
            LEFT JOIN work_order w ON pr.work_order_id = w.id
            LEFT JOIN pengguna r ON q.reviewer_id = r.id
            WHERE rec.nomor_penerimaan = ?
              AND NOT (q.tipe_qc = 'standar' AND q.nilai_qc IS NULL AND q.preparasi_id IS NULL)
            ORDER BY s.kode_sampel, q.tanggal_uji DESC
        ");
        $stQc->execute([$recFilter]);
        $qcList = $stQc->fetchAll();
    } else {
        $stH = $pdo->prepare("
            SELECT h.kode_uji, s.kode_sampel, s.jenis_material,
                   s.klien, s.metode_uji, s.tanggal_masuk,
                   h.parameter, h.nilai, h.satuan,
                   h.batas_min, h.batas_maks, h.metode,
                   p.nama AS analis, h.tanggal_uji, h.kesimpulan
            FROM hasil_uji h
            JOIN sampel s ON h.sampel_id = s.id
            LEFT JOIN pengguna p ON h.analis_id = p.id
            WHERE s.klien = ?
            ORDER BY s.kode_sampel, h.parameter
        ");
        $stH->execute([$klienFilter]);
        $hasilList = $stH->fetchAll();

        $stQc = $pdo->prepare("
            SELECT q.*, s.kode_sampel, s.jenis_material, s.klien,
                   w.nomor_wo, r.nama AS nama_reviewer
            FROM qc_sampel q
            JOIN sampel s ON q.sampel_id = s.id
            LEFT JOIN preparasi_sampel pr ON q.preparasi_id = pr.id
            LEFT JOIN work_order w ON pr.work_order_id = w.id
            LEFT JOIN pengguna r ON q.reviewer_id = r.id
            WHERE s.klien = ?
              AND NOT (q.tipe_qc = 'standar' AND q.nilai_qc IS NULL AND q.preparasi_id IS NULL)
            ORDER BY s.kode_sampel, q.tanggal_uji DESC
        ");
        $stQc->execute([$klienFilter]);
        $qcList = $stQc->fetchAll();
    }
}

// Jika tidak ada data sama sekali, kembalikan dengan pesan error
if (empty($hasilList) && empty($qcList)) {
    $_SESSION['msg'] = 'ERROR: Tidak ada data hasil uji maupun QC untuk dicetak menjadi sertifikat PDF.';
    $redirect = ($_GET['from'] ?? '') === 'qc'
        ? BASE_URL . '/pages/qc.php?tab=sertifikat'
        : BASE_URL . '/exports/export_pdf.php';
    header('Location: ' . $redirect);
    exit;
}

// ── Kelompokkan hasil uji per kode_sampel ─────────────────────
$grouped = [];
foreach ($hasilList as $h) {
    $key = $h['kode_sampel'];
    if (!isset($grouped[$key])) {
        $grouped[$key] = ['info' => $h, 'results' => []];
    }
    $grouped[$key]['results'][] = $h;
}

$paramList = array_values(array_unique(array_column($hasilList, 'parameter')));
sort($paramList);

$satuanList = array_unique(array_filter(array_column($hasilList, 'satuan')));
$unitHeader = count($satuanList) === 1 ? reset($satuanList) : '%';

$metodeList = array_unique(array_filter(array_column($hasilList, 'metode')));
if (empty($metodeList) && $sampelInfo && !empty($sampelInfo['metode_uji'])) {
    $metodeList = [$sampelInfo['metode_uji']];
}
$metodeStr = !empty($metodeList) ? implode(', ', $metodeList) : '-';

$materialList = array_unique(array_filter(array_merge(
    array_column($hasilList, 'jenis_material'),
    array_column($qcList, 'jenis_material')
)));
$materialStr = !empty($materialList) ? implode(', ', $materialList) : ($sampelInfo['jenis_material'] ?? '-');

$jumlahSampel = count($grouped) > 0
    ? count($grouped)
    : count(array_unique(array_column($qcList, 'kode_sampel')));

$tglTerimaRaw = $batchInfo['tanggal_terima']
    ?? ($sampelInfo['tanggal_terima'] ?? ($sampelInfo['tanggal_masuk'] ?? ($hasilList[0]['tanggal_masuk'] ?? date('Y-m-d'))));
$tglTerima = date('d/m/Y', strtotime($tglTerimaRaw));

$lastHasil = !empty($hasilList) ? end($hasilList) : null;
$lastQc    = !empty($qcList) ? $qcList[0] : null;
$tglAnalisaRaw = $lastHasil['tanggal_uji'] ?? ($lastQc['tanggal_uji'] ?? date('Y-m-d'));
$tglAnalisa = date('d/m/Y', strtotime($tglAnalisaRaw));

$analisList = [];
foreach ($hasilList as $h) {
    if (!empty($h['analis']) && !in_array($h['analis'], $analisList, true)) {
        $analisList[] = $h['analis'];
    }
}

$certSeed = $sampelInfo
    ? ($sampelInfo['kode_sampel'] . '_' . $tglAnalisaRaw)
    : ($klienFilter . '_' . $tglAnalisaRaw);
$certNum = $recFilter !== ''
    ? $recFilter . ($sampelInfo ? '-' . $sampelInfo['kode_sampel'] : '')
    : generateCertNum(null, $certSeed, $tglAnalisaRaw);

function ePdf($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function terbilangEn($n) {
    $w = [
        1=>'One',2=>'Two',3=>'Three',4=>'Four',5=>'Five',6=>'Six',7=>'Seven',
        8=>'Eight',9=>'Nine',10=>'Ten',11=>'Eleven',12=>'Twelve',13=>'Thirteen',
        14=>'Fourteen',15=>'Fifteen',16=>'Sixteen',17=>'SevenTeen',18=>'Eighteen',
        19=>'Nineteen',20=>'Twenty'
    ];
    return $w[$n] ?? (string)$n;
}

// ── Buat Dokumen TCPDF (A4 Portrait sesuai ROA_000552025.docx) ─
$pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
$pdf->SetCreator(APP_NAME);
$pdf->SetAuthor('PT. AISPEKTRA LABORATORY SERVICES');
$pdf->SetTitle('Report of Analysis - ' . $certNum);
$pdf->SetSubject('Report of Analysis');
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);
$pdf->SetMargins(22, 16, 20);
$pdf->SetAutoPageBreak(true, 16);
$pdf->SetCellPadding(0);
$pdf->SetLineWidth(0.2);
$pdf->SetFont('helvetica', '', 10);
$pdf->AddPage();

// ── KOP SURAT (Logo AIS + PT. AISPEKTRA LABORATORY SERVICES) ───
$logoPath = realpath(__DIR__ . '/../assets/img/logo_ais.jpg');
if (!$logoPath || !file_exists($logoPath)) {
    $logoPath = realpath(__DIR__ . '/../assets/img/logo_ais.jpeg');
}
if ($logoPath && file_exists($logoPath)) {
    $logoPath = str_replace('\\', '/', $logoPath);
    $pdf->Image($logoPath, 24, 15, 29, 0, '', '', '', false, 300, '', false, false, 0, false, false, false);
}

$kopTextHtml = '
<table cellpadding="0" cellspacing="0" border="0" width="100%">
    <tr>
        <td width="24%"></td>
        <td width="76%" align="left" valign="middle"><span style="font-size:14.5pt;font-weight:bold;color:#1F4E79;">PT. AISPEKTRA LABORATORY SERVICES</span><br><span style="font-size:9pt;font-weight:bold;color:#000000;line-height:1.4;">Office : Kompleks Puri Residence Blok D/7<br>Jl Tamalanrea Raya, Makassar 90245 Sulawesi Selatan<br>Telp/Fax. +62 4118994478 Email : <span style="color:#0563C1;text-decoration:underline;">info@aispektra.co.id</span></span></td>
    </tr>
</table>';
$pdf->SetY(17);
$pdf->writeHTML($kopTextHtml, true, false, true, false, '');

$pdf->SetY(max($pdf->GetY() + 3, 44));

// ── JUDUL REPORT OF ANALYSIS ─────────────────────────────────
$titleHtml = '
<div style="text-align:center;">
    <span style="font-size:11.5pt;font-weight:bold;color:#000000;">REPORT OF ANALYSIS</span><br>
    <span style="font-size:9.5pt;font-style:italic;color:#000000;">(Laporan Analisis)</span>
</div>';
$pdf->writeHTML($titleHtml, true, false, true, false, '');

$pdf->Ln(3);

// ── METADATA SERTIFIKAT (Kotak Abu-Abu #E7E6E6 sejajar margin) ──
$testReqLabel = !empty($paramList)
    ? 'Elemental (' . ePdf(implode(', ', $paramList)) . ')'
    : 'Quality Control Verification';
$jmlLabel = $jumlahSampel . ' (' . terbilangEn($jumlahSampel) . ')';

$metaRows = [
    ['<strong>Certificate Number</strong>/<em>Nomor Sertifikat</em>', ePdf($certNum)],
    ['<strong>Customer</strong>/<em>Pelanggan</em>', ePdf($klienFilter ?: '-')],
    ['<strong>Subject</strong> / <em>Hal</em>', 'Elemental Analysis'],
    ['<strong>Description of Sample</strong>/ <em>Keterangan Sampel</em>', ePdf($materialStr)],
    ['<strong>Number of Sample (s)</strong> / <em>Jumlah Sampel</em>', $jmlLabel],
    ['<strong>Form of Sample</strong> / <em>Bentuk Sampel</em>', 'Pulp / Wet Solid'],
    ['<strong>Test Required</strong> / <em>Analisa uji</em>', $testReqLabel],
    ['<strong>Date Received</strong>/ <em>Tanggal terima</em>', ePdf($tglTerima)],
    ['<strong>Date of Analysis</strong> / <em>Tanggal Analisa</em>', ePdf($tglAnalisa)],
    ['<strong>Method of Analysis</strong>/ <em>Metode analisa</em>', ePdf($metodeStr)],
    ['<strong>Reference</strong> / <em>Referensi</em>', '-'],
];

$metaHtml = '<table cellpadding="6" cellspacing="0" border="0" width="100%" bgcolor="#E7E6E6">
    <tr>
        <td width="8%"></td>
        <td width="92%">
            <table cellpadding="1.4" cellspacing="0" border="0" width="100%" style="font-size:9pt;color:#000000;">';
foreach ($metaRows as $mr) {
    $metaHtml .= '
                <tr>
                    <td width="51%" valign="top">' . $mr[0] . '</td>
                    <td width="3%" align="center" valign="top">:</td>
                    <td width="46%" valign="top">' . $mr[1] . '</td>
                </tr>';
}
$metaHtml .= '
            </table>
        </td>
    </tr>
</table>';
$pdf->writeHTML($metaHtml, true, false, true, false, '');

// ── TABEL RESULT (Header abu-abu #E7E6E6 sesuai DOCX) ────────
if (!empty($grouped)) {
    $pdf->Ln(2);
    $pdf->SetFont('helvetica', 'BU', 10);
    $pdf->SetTextColor(0, 0, 0);
    $pdf->Cell(0, 6, 'RESULT', 0, 1, 'C');
    $pdf->Ln(1);
    $pdf->SetFont('helvetica', '', 8.5);

    if (count($paramList) <= 10) {
        $colCount = count($paramList);
        $sampleW  = $colCount <= 3 ? 25 : 20;
        $remarksW = $colCount <= 3 ? 18 : 14;
        $paramTotalW = 100 - $sampleW - $remarksW;
        $paramW   = $colCount > 0 ? round($paramTotalW / $colCount, 2) : $paramTotalW;

        $tbl = '<table cellpadding="4" cellspacing="0" border="1" width="100%" style="border-color:#000000;font-size:8pt;text-align:center;color:#000000;">';
        $tbl .= '<thead>
            <tr bgcolor="#E7E6E6" style="font-weight:bold;">
                <th rowspan="2" width="' . $sampleW . '%">SAMPLE ID</th>';
        foreach ($paramList as $p) {
            $pLabel = str_replace(['Fe2O3', 'Al2O3', 'SiO2'], ['Fe<sub>2</sub>O<sub>3</sub>', 'Al<sub>2</sub>O<sub>3</sub>', 'SiO<sub>2</sub>'], ePdf($p));
            $tbl .= '<th width="' . $paramW . '%">' . $pLabel . '</th>';
        }
        $tbl .= '<th rowspan="2" width="' . $remarksW . '%">Remarks</th>
            </tr>
            <tr bgcolor="#E7E6E6" style="font-weight:bold;">
                <th colspan="' . max(1, $colCount) . '" width="' . $paramTotalW . '%">Unit (' . ePdf($unitHeader) . ')</th>
            </tr>
        </thead><tbody>';

        foreach ($grouped as $kode => $grp) {
            $paramMap = [];
            $kesAll   = [];
            foreach ($grp['results'] as $r) {
                $paramMap[$r['parameter']] = $r['nilai'];
                $kesAll[] = $r['kesimpulan'];
            }
            $remText = '';
            if (in_array('tidak_lulus', $kesAll, true)) {
                $remText = 'Tidak Lulus';
            }

            $tbl .= '<tr>';
            $tbl .= '<td width="' . $sampleW . '%" align="left"><strong>' . ePdf($kode) . '</strong></td>';
            foreach ($paramList as $p) {
                $val = $paramMap[$p] ?? null;
                if ($val === null || (float)$val == 0.0) {
                    $cellTxt = 'ND';
                } else {
                    $cellTxt = number_format((float)$val, 2, ',', '.');
                }
                $tbl .= '<td width="' . $paramW . '%">' . $cellTxt . '</td>';
            }
            $tbl .= '<td width="' . $remarksW . '%">' . ePdf($remText) . '</td>';
            $tbl .= '</tr>';
        }
        $tbl .= '</tbody></table>';
    } else {
        // Fallback jika parameter > 10 agar tetap muat rapi di A4 Portrait
        $tbl = '<table cellpadding="3" cellspacing="0" border="1" width="100%" style="border-color:#000000;font-size:8pt;text-align:center;color:#000000;">
            <thead>
                <tr bgcolor="#E7E6E6" style="font-weight:bold;">
                    <th width="22%">SAMPLE ID</th>
                    <th width="22%">Parameter</th>
                    <th width="18%">Hasil</th>
                    <th width="16%">Unit</th>
                    <th width="22%">Remarks</th>
                </tr>
            </thead><tbody>';
        foreach ($hasilList as $r) {
            $val = $r['nilai'];
            $cellTxt = ($val === null || (float)$val == 0.0) ? 'ND' : number_format((float)$val, 2, ',', '.');
            $tbl .= '<tr>
                <td width="22%" align="left"><strong>' . ePdf($r['kode_sampel']) . '</strong></td>
                <td width="22%">' . ePdf($r['parameter']) . '</td>
                <td width="18%">' . $cellTxt . '</td>
                <td width="16%">' . ePdf($r['satuan']) . '</td>
                <td width="22%">' . ($r['kesimpulan'] === 'tidak_lulus' ? 'Tidak Lulus' : 'Lulus') . '</td>
            </tr>';
        }
        $tbl .= '</tbody></table>';
    }

    $pdf->writeHTML($tbl, true, false, true, false, '');
    $pdf->Ln(1);
    $pdf->writeHTML('<div style="font-size:8.5pt;color:#000000;">Note : ND = Below Detection Level</div>', true, false, true, false, '');
}

// ── TABEL VALIDASI QC (hanya jika belum ada hasil_uji) ────────
if (empty($grouped) && !empty($qcList)) {
    $pdf->Ln(2);
    $pdf->SetFont('helvetica', 'BU', 9.5);
    $pdf->SetTextColor(0, 0, 0);
    $pdf->Cell(0, 6, 'QUALITY CONTROL (QC) VERIFICATION', 0, 1, 'C');
    $pdf->Ln(1);
    $pdf->SetFont('helvetica', '', 8);

    $qcTbl = '<table cellpadding="3" cellspacing="0" border="1" width="100%" style="border-color:#000000;font-size:7.5pt;text-align:center;color:#000000;">
        <thead>
            <tr bgcolor="#E7E6E6" style="font-weight:bold;">
                <th width="16%">Sample ID</th>
                <th width="12%">Tipe QC</th>
                <th width="13%">Parameter</th>
                <th width="13%">Terukur</th>
                <th width="12%">Expected</th>
                <th width="12%">% Recovery</th>
                <th width="10%">Flag</th>
                <th width="12%">Status</th>
            </tr>
        </thead><tbody>';

    foreach ($qcList as $q) {
        $recText = $q['persen_recovery'] !== null ? number_format((float)$q['persen_recovery'], 1, ',', '.') . '%' : 'N/A';
        $qcTbl .= '<tr>
            <td width="16%" align="left"><strong>' . ePdf($q['kode_sampel']) . '</strong></td>
            <td width="12%">' . ePdf(ucfirst($q['tipe_qc'])) . '</td>
            <td width="13%">' . ePdf($q['parameter'] ?? '-') . '</td>
            <td width="13%">' . ePdf(($q['nilai_qc'] ?? '-') . ' ' . ($q['satuan'] ?? '')) . '</td>
            <td width="12%">' . ePdf($q['nilai_expected'] ?? '-') . '</td>
            <td width="12%">' . $recText . '</td>
            <td width="10%"><strong>' . strtoupper(ePdf($q['flag'])) . '</strong></td>
            <td width="12%">' . ePdf(ucfirst($q['status_qc'] ?? 'pending')) . '</td>
        </tr>';
    }
    $qcTbl .= '</tbody></table>';
    $pdf->writeHTML($qcTbl, true, false, true, false, '');
}

// ── DISCLAIMER ───────────────────────────────────────────────
$pdf->Ln(3);
$disclaimerHtml = '
<p style="font-size:8.5pt;text-align:justify;line-height:1.45;color:#000000;">
    HASIL ANALISA TERSEBUT DIATAS HANYA MERUJUK PADA SAMPEL YANG DISERAHKAN<br>
    DIMANA PENGAMBILAN SAMPEL TERSEBUT TIDAK DILAKUKAN OLEH AISPEKTRA LABORATORY
</p>';
$pdf->writeHTML($disclaimerHtml, true, false, true, false, '');

// ── TANDA TANGAN ANALIS + QR CODE ────────────────────────────
$analisDisplay = !empty($analisList) ? implode(', ', $analisList) : ($_SESSION['nama'] ?? 'ANALIS');

$qrPayload = 'https://static.wixstatic.com/media/1d5361_4a3e09e2ef7e4dd2ab259fabb276003b~mv2.jpg';

$pdf->Ln(3);
$pdf->writeHTML('<div style="font-size:9.5pt;color:#000000;">ANALIS</div>', true, false, true, false, '');

$qrY = $pdf->GetY() + 1;
$qrStyle = [
    'border'        => 0,
    'vpadding'      => 2,
    'hpadding'      => 2,
    'fgcolor'       => [0, 0, 0],
    'bgcolor'       => [255, 255, 255],
    'module_width'  => 1,
    'module_height' => 1,
];
$pdf->write2DBarcode($qrPayload, 'QRCODE,M', 22, $qrY, 25, 25, $qrStyle, 'N');
$pdf->SetY($qrY + 26);

$pdf->writeHTML('<div style="font-size:9.5pt;color:#000000;">' . ePdf($analisDisplay) . '</div>', true, false, true, false, '');

// ── OUTPUT DIRECT DOWNLOAD ───────────────────────────────────
$safeName = preg_replace('/[^A-Za-z0-9_\-]/', '_', $certNum);
$filename = 'ROA_' . $safeName . '.pdf';
$pdf->Output($filename, 'D');
exit;
