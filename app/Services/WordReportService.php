<?php

namespace App\Services;

use App\Models\CashAdvance;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use PhpOffice\PhpWord\Element\Cell;
use PhpOffice\PhpWord\Element\Section;
use PhpOffice\PhpWord\Element\Table;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\Shared\Converter;
use PhpOffice\PhpWord\SimpleType\Jc;
use PhpOffice\PhpWord\SimpleType\JcTable;
use PhpOffice\PhpWord\SimpleType\TblWidth;
use PhpOffice\PhpWord\SimpleType\VerticalJc;
use PhpOffice\PhpWord\Style\Table as TableStyle;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Class WordReportService
 *
 * Layanan terpusat untuk menghasilkan dokumen laporan berformat Microsoft Word (.docx)
 * menggunakan library phpoffice/phpword dengan standar tata letak, tipografi, dan
 * pengaturan spacing (margin halaman, spasi antar paragraf, line-height, dan cell padding)
 * resmi PT Technodrives Indonesia untuk seluruh peran (Karyawan, Atasan, Finance, Direktur, Super Admin).
 *
 * Seluruh satuan ukuran tabel & margin dikonversi presisi ke Twips
 * (1 cm ≈ 567 twips; 1 pt = 20 twips) agar lebar dokumen konsisten pada kertas A4.
 */
class WordReportService
{
    // Palet Warna Resmi PT Technodrives Indonesia
    private const COLOR_NAVY = '050A1E';

    private const COLOR_ORANGE = 'FF3C00';

    private const COLOR_INK = '0F172A';

    private const COLOR_BODY = '334155';

    private const COLOR_MUTED = '64748B';

    private const COLOR_BORDER = 'CBD5E1';

    private const COLOR_SURFACE = 'F8FAFC';

    private const COLOR_SURFACE_ALT = 'F1F5F9';

    private const COLOR_EMERALD = '15803D';

    private const COLOR_ROSE = 'BE123C';

    private const COLOR_PURPLE = '7E22CE';

    private const COLOR_AMBER_BG = 'FFFBEB';

    private const COLOR_AMBER_TEXT = '92400E';

    // Dimensi Lebar Konten Bersih A4 (Margin 1.5 cm di semua sisi)
    // Portrait: 21.0 - 3.0 = 18.0 cm => 10.205 twips
    // Landscape: 29.7 - 3.0 = 26.7 cm => 15.137 twips
    private const A4_PORTRAIT_CONTENT_TWIPS = 10205;

    private const A4_LANDSCAPE_CONTENT_TWIPS = 15137;

    // Standar Spacing & Padding (dalam Twips: 20 twips = 1 pt)
    private const PAGE_MARGIN_CM = 1.5;

    private const LINE_HEIGHT_COMPACT = 1.1;

    private const LINE_HEIGHT_RELAXED = 1.15;

    private const SPACE_SECTION_BEFORE = 120; // 6 pt

    private const SPACE_SECTION_AFTER = 60;   // 3 pt

    private const SPACE_BLOCK_GAP = 80;       // 4 pt

    private const CELL_PAD_Y = 65;            // 3.25 pt atas/bawah sel tabel

    private const CELL_PAD_X = 95;            // 4.75 pt kiri/kanan sel tabel

    /**
     * Menginisialisasi instance PhpWord dengan font dan paragraph spacing default yang rapi.
     */
    private function createDocument(): PhpWord
    {
        // Wajib diaktifkan agar karakter &, <, > pada nama proyek/vendor tidak merusak XML .docx
        Settings::setOutputEscapingEnabled(true);

        $phpWord = new PhpWord;
        $phpWord->getSettings()->setUpdateFields(true);
        $phpWord->setDefaultFontName('Times New Roman');
        $phpWord->setDefaultFontSize(9.5);

        // Reset default paragraph spacing agar Word tidak menyisipkan jarak liar antar baris
        $phpWord->setDefaultParagraphStyle([
            'spaceBefore' => 0,
            'spaceAfter' => 0,
            'lineHeight' => self::LINE_HEIGHT_COMPACT,
        ]);

        return $phpWord;
    }

    /**
     * Menambahkan section A4 (portrait/landscape) dengan margin presisi dan footer nomor halaman otomatis.
     *
     * @return array{0: Section, 1: int}
     */
    private function addConfiguredSection(
        PhpWord $phpWord,
        string $footerLeftText,
        string $orientation = 'portrait'
    ): array {
        $isLandscape = $orientation === 'landscape';
        $contentWidth = $isLandscape ? self::A4_LANDSCAPE_CONTENT_TWIPS : self::A4_PORTRAIT_CONTENT_TWIPS;
        $margin = (int) round(Converter::cmToTwip(self::PAGE_MARGIN_CM));
        $headerFooterHeight = (int) round(Converter::cmToTwip(0.8));

        $section = $phpWord->addSection([
            'paperSize' => 'A4',
            'orientation' => $isLandscape ? 'landscape' : 'portrait',
            'marginTop' => $margin,
            'marginBottom' => $margin,
            'marginLeft' => $margin,
            'marginRight' => $margin,
            'headerHeight' => $headerFooterHeight,
            'footerHeight' => $headerFooterHeight,
        ]);

        $footer = $section->addFooter();
        $footerTable = $footer->addTable([
            'width' => $contentWidth,
            'unit' => TblWidth::TWIP,
            'layout' => TableStyle::LAYOUT_FIXED,
            'borderTopSize' => 4,
            'borderTopColor' => self::COLOR_BORDER,
            'cellMarginTop' => 60,
            'cellMarginBottom' => 0,
            'cellMarginLeft' => 0,
            'cellMarginRight' => 0,
        ]);
        $footerTable->addRow();

        $rightFooterWidth = 3500;
        $leftFooterWidth = $contentWidth - $rightFooterWidth;

        $footerTable->addCell($leftFooterWidth)->addText(
            $footerLeftText,
            ['size' => 8, 'color' => self::COLOR_MUTED],
            ['alignment' => Jc::START, 'spaceBefore' => 40, 'spaceAfter' => 0]
        );

        $footerTable->addCell($rightFooterWidth)->addPreserveText(
            'Halaman {PAGE} dari {NUMPAGES}',
            ['size' => 8, 'color' => self::COLOR_MUTED],
            ['alignment' => Jc::END, 'spaceBefore' => 40, 'spaceAfter' => 0]
        );

        return [$section, $contentWidth];
    }

    /**
     * Membangun Kop Surat (Letterhead) resmi PT Technodrives Indonesia dengan logo & metadata cetak.
     */
    private function addLetterhead(
        Section $section,
        int $contentWidth,
        string $documentTitle,
        string $documentSubtitle,
        ?string $highlightText = null,
        ?User $printedBy = null,
        ?string $extraRightNote = null
    ): void {
        $rightWidth = (int) round($contentWidth * 0.42);
        $leftWidth = $contentWidth - $rightWidth;

        $table = $section->addTable([
            'width' => $contentWidth,
            'unit' => TblWidth::TWIP,
            'layout' => TableStyle::LAYOUT_FIXED,
            'borderBottomSize' => 14,
            'borderBottomColor' => self::COLOR_NAVY,
            'cellMarginTop' => 0,
            'cellMarginBottom' => 120,
            'cellMarginLeft' => 0,
            'cellMarginRight' => 0,
        ]);

        $table->addRow();

        $leftCell = $table->addCell($leftWidth, ['valign' => VerticalJc::BOTTOM]);
        $logoPath = public_path('assets/images/logo-original.png');

        if (is_file($logoPath)) {
            $leftCell->addImage($logoPath, [
                'height' => 26,
                'wrappingStyle' => 'inline',
            ]);
        }

        $leftCell->addText(
            'PT TECHNODRIVES INDONESIA',
            ['size' => 13, 'bold' => true, 'color' => self::COLOR_NAVY],
            ['spaceBefore' => 40, 'spaceAfter' => 20, 'lineHeight' => 1.1]
        );
        $leftCell->addText(
            $documentSubtitle,
            ['size' => 8.5, 'color' => self::COLOR_BODY],
            ['spaceBefore' => 0, 'spaceAfter' => 15, 'lineHeight' => 1.1]
        );
        $leftCell->addText(
            'Jl. Rungkut Industri Raya No. 45, Surabaya, Jawa Timur',
            ['size' => 8, 'color' => self::COLOR_MUTED],
            ['spaceBefore' => 0, 'spaceAfter' => 0, 'lineHeight' => 1.1]
        );

        $rightCell = $table->addCell($rightWidth, ['valign' => VerticalJc::BOTTOM]);
        $titleLines = preg_split("/\r\n|\n|\r/", $documentTitle) ?: [$documentTitle];
        $lastTitleIdx = count($titleLines) - 1;
        foreach ($titleLines as $tIdx => $titleLine) {
            $rightCell->addText(
                trim($titleLine),
                ['size' => 10, 'bold' => true, 'color' => self::COLOR_NAVY],
                ['alignment' => Jc::END, 'spaceBefore' => 0, 'spaceAfter' => $tIdx === $lastTitleIdx ? 30 : 10, 'lineHeight' => 1.15]
            );
        }

        if ($highlightText) {
            $rightCell->addText(
                $highlightText,
                ['size' => 10.5, 'bold' => true, 'color' => self::COLOR_ORANGE, 'name' => 'Consolas'],
                ['alignment' => Jc::END, 'spaceBefore' => 0, 'spaceAfter' => 30]
            );
        }

        $rightCell->addText(
            'Dicetak: '.now('Asia/Jakarta')->format('d/m/Y H:i').' WIB',
            ['size' => 8, 'color' => self::COLOR_MUTED],
            ['alignment' => Jc::END, 'spaceBefore' => 0, 'spaceAfter' => 15]
        );

        if ($printedBy) {
            $rightCell->addText(
                'Oleh: '.$printedBy->name.' ('.strtoupper($printedBy->role).')',
                ['size' => 8, 'color' => self::COLOR_MUTED],
                ['alignment' => Jc::END, 'spaceBefore' => 0, 'spaceAfter' => $extraRightNote ? 15 : 0]
            );
        }

        if ($extraRightNote) {
            $rightCell->addText(
                $extraRightNote,
                ['size' => 8, 'bold' => true, 'color' => self::COLOR_NAVY],
                ['alignment' => Jc::END, 'spaceBefore' => 0, 'spaceAfter' => 0]
            );
        }

        $this->addVerticalSpacer($section, self::SPACE_BLOCK_GAP);
    }

    /**
     * Menambahkan judul sub-bagian dengan jarak atas/bawah terkontrol dan keepNext aktif.
     */
    private function addSectionHeading(Section $section, string $title): void
    {
        $section->addText(
            $title,
            ['size' => 9.5, 'bold' => true, 'color' => self::COLOR_NAVY],
            [
                'spaceBefore' => self::SPACE_SECTION_BEFORE,
                'spaceAfter' => self::SPACE_SECTION_AFTER,
                'keepNext' => true,
            ]
        );
    }

    /**
     * DOKUMEN 1: Lembar Pertanggungjawaban & Rincian Cash Advance (Semua Role).
     */
    public function buildRincianCA(CashAdvance $ca, ?User $printedBy = null): PhpWord
    {
        $ca->loadMissing(['user.manager', 'atasan', 'atasanApprover', 'approver', 'closer', 'expenses.attachments']);

        $phpWord = $this->createDocument();
        [$section, $contentWidth] = $this->addConfiguredSection(
            $phpWord,
            "PT Technodrives Indonesia — Rincian {$ca->ca_number}",
            'portrait'
        );

        $this->addLetterhead(
            $section,
            $contentWidth,
            "LEMBAR PERTANGGUNGJAWABAN\nCASH ADVANCE",
            'Engineering, Drives & Automation Systems',
            $ca->ca_number,
            $printedBy
        );

        // Blok Informasi Karyawan, Proyek, Pencairan & Status (4 Kolom Sejajar)
        $metaTable = $section->addTable([
            'width' => $contentWidth,
            'unit' => TblWidth::TWIP,
            'layout' => TableStyle::LAYOUT_FIXED,
            'borderSize' => 4,
            'borderColor' => self::COLOR_BORDER,
            'borderInsideVSize' => 4,
            'borderInsideVColor' => self::COLOR_BORDER,
            'borderInsideHSize' => 0,
            'cellMarginTop' => self::CELL_PAD_Y,
            'cellMarginBottom' => self::CELL_PAD_Y,
            'cellMarginLeft' => self::CELL_PAD_X,
            'cellMarginRight' => self::CELL_PAD_X,
        ]);
        $metaTable->addRow(null, ['cantSplit' => true]);

        $metaCellStyle = ['bgColor' => self::COLOR_SURFACE, 'valign' => VerticalJc::TOP];

        $this->addLabelValueBlock(
            $metaTable->addCell(2500, $metaCellStyle),
            'NAMA KARYAWAN',
            $ca->user?->name ?? '-',
            $ca->user?->department ?: '-'
        );

        $this->addLabelValueBlock(
            $metaTable->addCell(3305, $metaCellStyle),
            'PROYEK & KATEGORI',
            $ca->project_name,
            'Kode: '.($ca->project_code ?: '-').($ca->category ? ' • '.$ca->category_label : '')
        );

        $this->addLabelValueBlock(
            $metaTable->addCell(2400, $metaCellStyle),
            'TANGGAL DICAIRKAN',
            $ca->disbursed_at ? $ca->disbursed_at->format('d/m/Y') : '-',
            'Ref: '.($ca->disbursement_ref ?: '-')
        );

        $c4 = $metaTable->addCell(2000, $metaCellStyle);
        $c4->addText(
            'STATUS CA',
            ['size' => 7.5, 'bold' => true, 'color' => self::COLOR_MUTED],
            ['alignment' => Jc::END, 'spaceBefore' => 0, 'spaceAfter' => 30]
        );
        $c4->addText(
            $this->formatCaStatus($ca),
            ['size' => 9, 'bold' => true, 'color' => $ca->status === 'REJECTED' ? self::COLOR_ROSE : self::COLOR_NAVY],
            ['alignment' => Jc::END, 'spaceBefore' => 0, 'spaceAfter' => 0, 'lineHeight' => 1.15]
        );

        $this->addVerticalSpacer($section, self::SPACE_BLOCK_GAP);

        // Ringkasan 5 Kartu Saldo
        $initialAmount = (float) ($ca->approved_amount ?: $ca->requested_amount);
        $balanceText = $ca->status === 'CLOSED'
            ? 'Rp 0 (Lunas)'
            : $this->formatRupiah($ca->current_balance);
        $settlementText = $ca->status === 'CLOSED'
            ? 'Rp 0 (Selesai)'
            : $this->formatRupiah($ca->settlement_result);

        $this->addSummaryCardGrid($section, $contentWidth, [
            ['label' => 'CA DISETUJUI', 'value' => $this->formatRupiah($initialAmount), 'color' => self::COLOR_INK, 'bg' => self::COLOR_SURFACE],
            ['label' => 'TOP-UP (+)', 'value' => '+'.$this->formatRupiah($ca->disbursed_topups_total), 'color' => self::COLOR_EMERALD, 'bg' => self::COLOR_SURFACE],
            ['label' => 'PENGELUARAN (-)', 'value' => '-'.$this->formatRupiah($ca->recorded_expenses_total), 'color' => self::COLOR_ROSE, 'bg' => self::COLOR_SURFACE],
            ['label' => 'SISA SALDO KAS', 'value' => $balanceText, 'color' => $ca->status === 'CLOSED' ? self::COLOR_EMERALD : self::COLOR_NAVY, 'bg' => self::COLOR_SURFACE],
            ['label' => 'HASIL SETTLEMENT', 'value' => $settlementText, 'color' => $ca->status === 'CLOSED' ? self::COLOR_EMERALD : self::COLOR_AMBER_TEXT, 'bg' => self::COLOR_AMBER_BG],
        ]);

        // Tujuan Pengajuan
        $plainPurpose = $ca->purpose_plain;
        if ($plainPurpose !== '') {
            $this->addSectionHeading($section, 'TUJUAN PENGAJUAN & RUANG LINGKUP PROYEK');
            $purposeTable = $section->addTable([
                'width' => $contentWidth,
                'unit' => TblWidth::TWIP,
                'layout' => TableStyle::LAYOUT_FIXED,
                'borderSize' => 4,
                'borderColor' => self::COLOR_BORDER,
                'cellMarginTop' => 80,
                'cellMarginBottom' => 80,
                'cellMarginLeft' => self::CELL_PAD_X,
                'cellMarginRight' => self::CELL_PAD_X,
            ]);
            $purposeTable->addRow(null, ['cantSplit' => true]);
            $purposeTable->addCell($contentWidth, ['bgColor' => 'FFFFFF'])->addText(
                $plainPurpose,
                ['size' => 9, 'color' => self::COLOR_BODY],
                ['spaceBefore' => 0, 'spaceAfter' => 0, 'lineHeight' => self::LINE_HEIGHT_RELAXED]
            );
        }

        // Tabel Rincian Pengeluaran (10.205 twips)
        $this->addSectionHeading($section, 'RINCIAN PENGELUARAN / STRUK PERTANGGUNGJAWABAN');

        $colWidths = [
            'no' => 500,
            'date' => 1150,
            'desc' => 2805,
            'vendor' => 1700,
            'cat' => 1350,
            'amount' => 1600,
            'status' => 1100,
        ];

        $expTable = $this->createDataTable($section, $contentWidth, [
            [$colWidths['no'], 'NO', Jc::CENTER],
            [$colWidths['date'], 'TANGGAL', Jc::CENTER],
            [$colWidths['desc'], 'KETERANGAN', Jc::START],
            [$colWidths['vendor'], 'VENDOR', Jc::START],
            [$colWidths['cat'], 'KATEGORI', Jc::START],
            [$colWidths['amount'], 'NOMINAL (RP)', Jc::END],
            [$colWidths['status'], 'STATUS', Jc::CENTER],
        ]);

        $expenses = $ca->expenses ?? collect();
        if ($expenses->isEmpty()) {
            $this->addEmptyTableRow($expTable, $contentWidth, 7, 'Belum ada pengeluaran tercatat pada dokumen Cash Advance ini.');
        } else {
            foreach ($expenses as $idx => $exp) {
                $isVoid = $exp->verification_status === 'VOID';
                $rowBg = $isVoid ? 'F1F5F9' : ($idx % 2 === 1 ? self::COLOR_SURFACE : 'FFFFFF');
                $strike = $isVoid;

                $expTable->addRow(null, ['cantSplit' => true]);

                $expTable->addCell($colWidths['no'], ['bgColor' => $rowBg, 'valign' => VerticalJc::CENTER])
                    ->addText((string) ($idx + 1), ['size' => 8.5, 'color' => self::COLOR_MUTED, 'strikethrough' => $strike], ['alignment' => Jc::CENTER]);

                $dateStr = $exp->transaction_date ? $exp->transaction_date->format('d/m/Y') : '-';
                $expTable->addCell($colWidths['date'], ['bgColor' => $rowBg, 'valign' => VerticalJc::CENTER])
                    ->addText($dateStr, ['size' => 8.5, 'color' => self::COLOR_BODY, 'strikethrough' => $strike], ['alignment' => Jc::CENTER]);

                $descCell = $expTable->addCell($colWidths['desc'], ['bgColor' => $rowBg, 'valign' => VerticalJc::CENTER]);
                $descCell->addText(
                    $exp->description,
                    ['size' => 8.5, 'bold' => true, 'color' => $isVoid ? self::COLOR_MUTED : self::COLOR_INK, 'strikethrough' => $strike],
                    ['spaceBefore' => 0, 'spaceAfter' => ($exp->is_talangan || $exp->is_late) ? 20 : 0, 'lineHeight' => self::LINE_HEIGHT_COMPACT]
                );
                if ($exp->is_talangan || $exp->is_late) {
                    $tags = [];
                    if ($exp->is_talangan) {
                        $tags[] = '[Talangan Pribadi]';
                    }
                    if ($exp->is_late) {
                        $tags[] = '[Terlambat > H+1]';
                    }
                    $descCell->addText(
                        implode('  ', $tags),
                        ['size' => 7.5, 'bold' => true, 'color' => self::COLOR_AMBER_TEXT],
                        ['spaceBefore' => 0, 'spaceAfter' => 0]
                    );
                }

                $expTable->addCell($colWidths['vendor'], ['bgColor' => $rowBg, 'valign' => VerticalJc::CENTER])
                    ->addText($exp->vendor_name ?: '-', ['size' => 8.5, 'color' => self::COLOR_BODY, 'strikethrough' => $strike], ['lineHeight' => self::LINE_HEIGHT_COMPACT]);

                $expTable->addCell($colWidths['cat'], ['bgColor' => $rowBg, 'valign' => VerticalJc::CENTER])
                    ->addText($exp->category_label, ['size' => 8, 'color' => self::COLOR_BODY, 'strikethrough' => $strike], ['lineHeight' => self::LINE_HEIGHT_COMPACT]);

                $expTable->addCell($colWidths['amount'], ['bgColor' => $rowBg, 'valign' => VerticalJc::CENTER])
                    ->addText(
                        number_format((float) $exp->amount, 0, ',', '.'),
                        ['size' => 8.5, 'bold' => true, 'color' => $isVoid ? self::COLOR_MUTED : self::COLOR_INK, 'name' => 'Consolas', 'strikethrough' => $strike],
                        ['alignment' => Jc::END]
                    );

                [$vLabel, $vColor] = $this->formatExpenseStatus($exp->verification_status);
                $expTable->addCell($colWidths['status'], ['bgColor' => $rowBg, 'valign' => VerticalJc::CENTER])
                    ->addText($vLabel, ['size' => 8, 'bold' => true, 'color' => $vColor], ['alignment' => Jc::CENTER]);
            }
        }

        // Baris Total Pengeluaran Valid
        $expTable->addRow(null, ['cantSplit' => true]);
        $expTable->addCell(
            $colWidths['no'] + $colWidths['date'] + $colWidths['desc'] + $colWidths['vendor'] + $colWidths['cat'],
            ['gridSpan' => 5, 'bgColor' => self::COLOR_SURFACE_ALT, 'valign' => VerticalJc::CENTER]
        )->addText(
            'TOTAL PENGELUARAN VALID',
            ['size' => 8.5, 'bold' => true, 'color' => self::COLOR_NAVY],
            ['alignment' => Jc::END]
        );

        $expTable->addCell($colWidths['amount'], ['bgColor' => self::COLOR_SURFACE_ALT, 'valign' => VerticalJc::CENTER])
            ->addText(
                $this->formatRupiah($ca->valid_expenses_total),
                ['size' => 9, 'bold' => true, 'color' => self::COLOR_EMERALD, 'name' => 'Consolas'],
                ['alignment' => Jc::END]
            );

        $expTable->addCell($colWidths['status'], ['bgColor' => self::COLOR_SURFACE_ALT]);

        $this->addExpenseAttachmentsSection($section, $contentWidth, $expenses);

        $this->addVerticalSpacer($section, 60);

        $activeDirekturName = User::where('role', 'direktur')->where('is_active', true)->orderBy('id')->value('name');

        $signers = [
            [
                'role_header' => 'Dibuat Oleh (Pemohon),',
                'name' => $ca->user?->name ?: '(...........................)',
                'title' => $ca->user?->department ?: ucfirst($ca->user?->role ?? 'Karyawan'),
            ],
            [
                'role_header' => 'Disetujui Oleh (Atasan),',
                'name' => $ca->atasanApprover?->name ?: ($ca->atasan?->name ?: ($ca->user?->manager?->name ?: '(...........................)')),
                'title' => 'Atasan Langsung',
            ],
            [
                'role_header' => 'Disetujui Oleh (Direksi),',
                'name' => $ca->approver?->name ?: ($activeDirekturName ?: '(...........................)'),
                'title' => 'Direksi',
            ],
        ];

        $this->addSignatureBlock($section, $contentWidth, $signers);

        return $phpWord;
    }

    /**
     * DOKUMEN 2: Laporan Daftar Cash Advance (Karyawan, Atasan, Finance, Direktur, Super Admin).
     */
    public function buildDaftarCA(
        Collection $cashAdvances,
        ?User $printedBy = null,
        ?string $statusFilter = null,
        ?string $searchFilter = null,
        ?string $categoryFilter = null
    ): PhpWord {
        $phpWord = $this->createDocument();
        $isKaryawan = $printedBy?->isKaryawan() ?? false;
        $docTitle = $isKaryawan ? "LAPORAN CASH ADVANCE\nSAYA" : "LAPORAN DAFTAR\nCASH ADVANCE";

        [$section, $contentWidth] = $this->addConfiguredSection(
            $phpWord,
            "PT Technodrives Indonesia — {$docTitle}",
            'portrait'
        );

        $filterNotes = [];
        if ($categoryFilter) {
            $catName = CashAdvance::CATEGORIES[$categoryFilter] ?? $categoryFilter;
            $filterNotes[] = "Kategori: {$catName}";
        }
        if ($statusFilter) {
            $filterNotes[] = "Status: {$statusFilter}";
        }
        if ($searchFilter) {
            $filterNotes[] = "Kata Kunci: \"{$searchFilter}\"";
        }

        $this->addLetterhead(
            $section,
            $contentWidth,
            $docTitle,
            'Sistem Pengelolaan Cash Advance & Settlement',
            $cashAdvances->count().' Dokumen',
            $printedBy,
            ! empty($filterNotes) ? implode(' | ', $filterNotes) : null
        );

        // Ringkasan 3 Kartu
        $totalDisetujui = $cashAdvances->sum(fn ($c) => (float) ($c->approved_amount ?: $c->requested_amount));
        $totalSaldoAktif = $cashAdvances->sum(fn ($c) => (float) $c->current_balance);
        $totalOverdue = $cashAdvances->filter->is_overdue->count();

        $this->addSummaryCardGrid($section, $contentWidth, [
            ['label' => 'TOTAL DOKUMEN CA', 'value' => $cashAdvances->count().' Dokumen', 'color' => self::COLOR_NAVY, 'bg' => self::COLOR_SURFACE],
            ['label' => 'TOTAL NILAI PENGAJUAN / DISETUJUI', 'value' => $this->formatRupiah($totalDisetujui), 'color' => self::COLOR_INK, 'bg' => self::COLOR_SURFACE],
            ['label' => 'TOTAL SISA SALDO KAS', 'value' => $this->formatRupiah($totalSaldoAktif), 'color' => $totalSaldoAktif > 0 ? self::COLOR_ORANGE : self::COLOR_EMERALD, 'bg' => self::COLOR_SURFACE],
            ['label' => 'LEWAT JATUH TEMPO', 'value' => $totalOverdue.' CA', 'color' => $totalOverdue > 0 ? self::COLOR_ROSE : self::COLOR_EMERALD, 'bg' => $totalOverdue > 0 ? self::COLOR_AMBER_BG : self::COLOR_SURFACE],
        ]);

        $this->addSectionHeading($section, 'REKAPITULASI DAFTAR CASH ADVANCE');

        // Total lebar = 10.205 twips
        $colWidths = [
            'no' => 450,
            'ca_num' => 1600,
            'user' => 1700,
            'project' => 2505,
            'balance' => 1550,
            'duration' => 950,
            'status' => 1450,
        ];

        $table = $this->createDataTable($section, $contentWidth, [
            [$colWidths['no'], 'NO', Jc::CENTER],
            [$colWidths['ca_num'], 'NO. CA', Jc::START],
            [$colWidths['user'], 'PEMOHON', Jc::START],
            [$colWidths['project'], 'PROYEK', Jc::START],
            [$colWidths['balance'], 'SISA SALDO', Jc::END],
            [$colWidths['duration'], 'DURASI', Jc::CENTER],
            [$colWidths['status'], 'STATUS', Jc::CENTER],
        ]);

        if ($cashAdvances->isEmpty()) {
            $this->addEmptyTableRow($table, $contentWidth, 7, 'Tidak ada data Cash Advance yang sesuai dengan filter.');
        } else {
            foreach ($cashAdvances as $idx => $ca) {
                $rowBg = $idx % 2 === 1 ? self::COLOR_SURFACE : 'FFFFFF';
                $table->addRow(null, ['cantSplit' => true]);

                $table->addCell($colWidths['no'], ['bgColor' => $rowBg, 'valign' => VerticalJc::CENTER])
                    ->addText((string) ($idx + 1), ['size' => 8.5, 'color' => self::COLOR_MUTED], ['alignment' => Jc::CENTER]);

                $table->addCell($colWidths['ca_num'], ['bgColor' => $rowBg, 'valign' => VerticalJc::CENTER])
                    ->addText($ca->ca_number, ['size' => 8.5, 'bold' => true, 'color' => self::COLOR_NAVY, 'name' => 'Consolas']);

                $userCell = $table->addCell($colWidths['user'], ['bgColor' => $rowBg, 'valign' => VerticalJc::CENTER]);
                $userCell->addText($ca->user?->name ?? '-', ['size' => 8.5, 'bold' => true, 'color' => self::COLOR_INK], ['spaceAfter' => 15]);
                $userCell->addText($ca->user?->department ?: 'Staff', ['size' => 7.5, 'color' => self::COLOR_MUTED]);

                $projCell = $table->addCell($colWidths['project'], ['bgColor' => $rowBg, 'valign' => VerticalJc::CENTER]);
                $projCell->addText($ca->project_name, ['size' => 8.5, 'bold' => true, 'color' => self::COLOR_INK], ['spaceAfter' => 15, 'lineHeight' => self::LINE_HEIGHT_COMPACT]);
                $projSub = $projCell->addTextRun(['spaceBefore' => 0, 'spaceAfter' => 0]);
                $projSub->addText($ca->project_code ?: '-', ['size' => 7.5, 'color' => self::COLOR_MUTED, 'name' => 'Consolas']);
                if ($ca->category) {
                    $projSub->addText('  •  '.$ca->category_label, ['size' => 7.5, 'bold' => true, 'color' => $ca->category_hex_color]);
                }

                $balText = $ca->status === 'CLOSED'
                    ? 'Rp 0 (Lunas)'
                    : $this->formatRupiah((float) $ca->current_balance);
                $balColor = ($ca->status === 'CLOSED' || $ca->current_balance == 0) ? self::COLOR_EMERALD : self::COLOR_ORANGE;
                $table->addCell($colWidths['balance'], ['bgColor' => $rowBg, 'valign' => VerticalJc::CENTER])
                    ->addText($balText, ['size' => 8.5, 'bold' => true, 'color' => $balColor, 'name' => 'Consolas'], ['alignment' => Jc::END]);

                if (in_array($ca->status, ['ACTIVE', 'NEED_SETTLEMENT'], true)) {
                    $durText = $ca->is_overdue ? 'OVERDUE' : ($ca->days_remaining.' hr');
                    $durColor = $ca->is_overdue ? self::COLOR_ROSE : self::COLOR_INK;
                } elseif ($ca->status === 'CLOSED') {
                    $durText = 'Selesai';
                    $durColor = self::COLOR_MUTED;
                } else {
                    $durText = '-';
                    $durColor = self::COLOR_MUTED;
                }
                $table->addCell($colWidths['duration'], ['bgColor' => $rowBg, 'valign' => VerticalJc::CENTER])
                    ->addText($durText, ['size' => 8, 'bold' => $ca->is_overdue, 'color' => $durColor], ['alignment' => Jc::CENTER]);

                $table->addCell($colWidths['status'], ['bgColor' => $rowBg, 'valign' => VerticalJc::CENTER])
                    ->addText($this->formatCaStatus($ca), ['size' => 8, 'bold' => true, 'color' => $ca->status === 'REJECTED' ? self::COLOR_ROSE : self::COLOR_BODY], ['alignment' => Jc::CENTER, 'lineHeight' => 1.1]);
            }
        }

        return $phpWord;
    }

    /**
     * DOKUMEN 3: Laporan Rekapitulasi Bulanan Pajak & Pembukuan (Finance, Direktur, Super Admin).
     * Menggunakan A4 Landscape (15.137 twips) agar tabel kategori dan daftar CA 8-kolom muat 1 baris rapi.
     */
    public function buildRekapBulanan(
        int|string $month,
        int|string $year,
        Collection $cas,
        float $totalCAInitial,
        float $totalTopup,
        float $totalDana,
        array $categories,
        float $totalValidExpense,
        float $totalRefund,
        ?User $printedBy = null
    ): PhpWord {
        $phpWord = $this->createDocument();
        $periodLabel = Carbon::create(null, (int) $month, 1)->translatedFormat('F').' '.$year;

        [$section, $contentWidth] = $this->addConfiguredSection(
            $phpWord,
            "PT Technodrives Indonesia — Rekap Bulanan {$periodLabel}",
            'landscape'
        );

        $this->addLetterhead(
            $section,
            $contentWidth,
            "REKAPITULASI BULANAN\nCASH ADVANCE & BIAYA FISKAL",
            'Departemen Finance, Accounting & Perpajakan',
            "Periode: {$periodLabel}",
            $printedBy,
            "Total Dokumen: {$cas->count()} CA"
        );

        // 4 Kartu Ringkasan Keuangan
        $openCount = $cas->whereNotIn('status', ['CLOSED', 'REJECTED'])->count();
        $this->addSummaryCardGrid($section, $contentWidth, [
            ['label' => 'TOTAL DANA DICAIRKAN', 'value' => $this->formatRupiah($totalDana), 'color' => self::COLOR_INK, 'bg' => self::COLOR_SURFACE],
            ['label' => 'BIAYA VALID (PAJAK)', 'value' => $this->formatRupiah($totalValidExpense), 'color' => self::COLOR_EMERALD, 'bg' => self::COLOR_SURFACE],
            ['label' => 'TOTAL REFUND MASUK', 'value' => $this->formatRupiah($totalRefund), 'color' => self::COLOR_PURPLE, 'bg' => self::COLOR_SURFACE],
            ['label' => 'BELUM SELESAI', 'value' => $openCount.' Dokumen', 'color' => self::COLOR_AMBER_TEXT, 'bg' => self::COLOR_AMBER_BG],
        ]);

        // Tabel 1: Rincian Biaya Riil per Kategori (15.137 twips)
        $this->addSectionHeading($section, 'RINCIAN BIAYA RIIL PER KATEGORI (PEMBUKUAN & SPT MASA)');

        $catWidths = ['cat' => 3600, 'desc' => 7437, 'val' => 2600, 'pct' => 1500];
        $catTable = $this->createDataTable($section, $contentWidth, [
            [$catWidths['cat'], 'KATEGORI BEBAN', Jc::START],
            [$catWidths['desc'], 'KETERANGAN AKUN PEMBUKUAN', Jc::START],
            [$catWidths['val'], 'TOTAL VALID (RP)', Jc::END],
            [$catWidths['pct'], 'PORSI (%)', Jc::END],
        ]);

        $catRows = [
            ['Material & Perlengkapan', 'Pembelian kabel, konektor, sparepart lokal proyek', (float) ($categories['material'] ?? 0)],
            ['Transportasi & BBM', 'BBM kendaraan operasional, struk tol, tiket perjalanan tim', (float) ($categories['transport'] ?? 0)],
            ['Sewa Alat & Kendaraan', 'Sewa scaffolding, crane kecil, pickup lokal, alat ukur', (float) ($categories['sewa_alat'] ?? 0)],
            ['Konsumsi & Penginapan', 'Hotel teknisi lapangan, makan dinas lembur', (float) ($categories['konsumsi'] ?? 0)],
            ['Lain-lain Operasional', 'Fotokopi berkas, perijinan kawasan industri, porter, dll', (float) ($categories['lainnya'] ?? 0)],
        ];

        foreach ($catRows as $idx => [$label, $desc, $val]) {
            $bg = $idx % 2 === 1 ? self::COLOR_SURFACE : 'FFFFFF';
            $pct = $totalValidExpense > 0 ? number_format(($val / $totalValidExpense) * 100, 1).'%' : '0%';

            $catTable->addRow(null, ['cantSplit' => true]);
            $catTable->addCell($catWidths['cat'], ['bgColor' => $bg, 'valign' => VerticalJc::CENTER])
                ->addText($label, ['size' => 8.5, 'bold' => true, 'color' => self::COLOR_INK]);
            $catTable->addCell($catWidths['desc'], ['bgColor' => $bg, 'valign' => VerticalJc::CENTER])
                ->addText($desc, ['size' => 8, 'color' => self::COLOR_MUTED], ['lineHeight' => self::LINE_HEIGHT_COMPACT]);
            $catTable->addCell($catWidths['val'], ['bgColor' => $bg, 'valign' => VerticalJc::CENTER])
                ->addText($this->formatRupiah($val), ['size' => 8.5, 'bold' => true, 'color' => self::COLOR_INK, 'name' => 'Consolas'], ['alignment' => Jc::END]);
            $catTable->addCell($catWidths['pct'], ['bgColor' => $bg, 'valign' => VerticalJc::CENTER])
                ->addText($pct, ['size' => 8.5, 'bold' => true, 'color' => self::COLOR_BODY, 'name' => 'Consolas'], ['alignment' => Jc::END]);
        }

        // Baris Total Beban Riil
        $catTable->addRow(null, ['cantSplit' => true]);
        $catTable->addCell($catWidths['cat'] + $catWidths['desc'], ['gridSpan' => 2, 'bgColor' => self::COLOR_SURFACE_ALT, 'valign' => VerticalJc::CENTER])
            ->addText('TOTAL BEBAN RIIL DIAKUI', ['size' => 8.5, 'bold' => true, 'color' => self::COLOR_NAVY], ['alignment' => Jc::START]);
        $catTable->addCell($catWidths['val'], ['bgColor' => self::COLOR_SURFACE_ALT, 'valign' => VerticalJc::CENTER])
            ->addText($this->formatRupiah($totalValidExpense), ['size' => 9, 'bold' => true, 'color' => self::COLOR_EMERALD, 'name' => 'Consolas'], ['alignment' => Jc::END]);
        $catTable->addCell($catWidths['pct'], ['bgColor' => self::COLOR_SURFACE_ALT, 'valign' => VerticalJc::CENTER])
            ->addText('100%', ['size' => 8.5, 'bold' => true, 'color' => self::COLOR_NAVY, 'name' => 'Consolas'], ['alignment' => Jc::END]);

        // Tabel 2: Daftar CA Bulan Terpilih (15.137 twips)
        $this->addSectionHeading($section, 'DAFTAR CASH ADVANCE BULAN TERPILIH');

        $caWidths = [
            'no' => 1650,
            'emp' => 2000,
            'proj' => 3387,
            'status' => 1700,
            'awal' => 1600,
            'topup' => 1600,
            'valid' => 1600,
            'refund' => 1600,
        ]; // Jumlah = 15.137

        $caTable = $this->createDataTable($section, $contentWidth, [
            [$caWidths['no'], 'NO. CA', Jc::START],
            [$caWidths['emp'], 'KARYAWAN', Jc::START],
            [$caWidths['proj'], 'PROYEK', Jc::START],
            [$caWidths['status'], 'STATUS', Jc::CENTER],
            [$caWidths['awal'], 'CA AWAL', Jc::END],
            [$caWidths['topup'], 'TOP-UP', Jc::END],
            [$caWidths['valid'], 'BIAYA VALID', Jc::END],
            [$caWidths['refund'], 'REFUND SISA', Jc::END],
        ]);

        if ($cas->isEmpty()) {
            $this->addEmptyTableRow($caTable, $contentWidth, 8, 'Tidak ada transaksi Cash Advance pada periode bulan ini.');
        } else {
            foreach ($cas as $idx => $c) {
                $bg = $idx % 2 === 1 ? self::COLOR_SURFACE : 'FFFFFF';
                $caTable->addRow(null, ['cantSplit' => true]);

                $caTable->addCell($caWidths['no'], ['bgColor' => $bg, 'valign' => VerticalJc::CENTER])
                    ->addText($c->ca_number, ['size' => 8.5, 'bold' => true, 'color' => self::COLOR_NAVY, 'name' => 'Consolas']);
                $caTable->addCell($caWidths['emp'], ['bgColor' => $bg, 'valign' => VerticalJc::CENTER])
                    ->addText($c->user?->name ?? '-', ['size' => 8.5, 'bold' => true, 'color' => self::COLOR_INK]);
                $caTable->addCell($caWidths['proj'], ['bgColor' => $bg, 'valign' => VerticalJc::CENTER])
                    ->addText($c->project_name, ['size' => 8.5, 'color' => self::COLOR_BODY], ['lineHeight' => self::LINE_HEIGHT_COMPACT]);
                $caTable->addCell($caWidths['status'], ['bgColor' => $bg, 'valign' => VerticalJc::CENTER])
                    ->addText($this->formatCaStatus($c), ['size' => 8, 'bold' => true, 'color' => self::COLOR_BODY], ['alignment' => Jc::CENTER, 'lineHeight' => 1.1]);
                $caTable->addCell($caWidths['awal'], ['bgColor' => $bg, 'valign' => VerticalJc::CENTER])
                    ->addText($this->formatRupiah((float) ($c->approved_amount ?: $c->requested_amount)), ['size' => 8.5, 'color' => self::COLOR_INK, 'name' => 'Consolas'], ['alignment' => Jc::END]);
                $caTable->addCell($caWidths['topup'], ['bgColor' => $bg, 'valign' => VerticalJc::CENTER])
                    ->addText($this->formatRupiah((float) $c->disbursed_topups_total), ['size' => 8.5, 'color' => self::COLOR_EMERALD, 'name' => 'Consolas'], ['alignment' => Jc::END]);
                $caTable->addCell($caWidths['valid'], ['bgColor' => $bg, 'valign' => VerticalJc::CENTER])
                    ->addText($this->formatRupiah((float) $c->valid_expenses_total), ['size' => 8.5, 'bold' => true, 'color' => self::COLOR_INK, 'name' => 'Consolas'], ['alignment' => Jc::END]);
                $caTable->addCell($caWidths['refund'], ['bgColor' => $bg, 'valign' => VerticalJc::CENTER])
                    ->addText($this->formatRupiah((float) $c->settlement_refund_amount), ['size' => 8.5, 'color' => self::COLOR_PURPLE, 'name' => 'Consolas'], ['alignment' => Jc::END]);
            }
        }

        $this->addVerticalSpacer($section, 60);
        $financeUser = ($printedBy && $printedBy->isFinance())
            ? $printedBy
            : User::where('role', 'finance')->where('is_active', true)->orderBy('id')->first();
        $direkturUser = ($printedBy && $printedBy->isDirektur())
            ? $printedBy
            : User::where('role', 'direktur')->where('is_active', true)->orderBy('id')->first();

        $this->addSignatureBlock($section, $contentWidth, [
            [
                'role_header' => 'Dibuat Oleh (Finance & Pajak),',
                'name' => $financeUser?->name ?: ($printedBy?->name ?: '(...........................)'),
                'title' => 'Finance & Accounting',
            ],
            [
                'role_header' => 'Mengetahui & Menyetujui,',
                'name' => $direkturUser?->name ?: '(...........................)',
                'title' => 'Direktur',
            ],
        ]);

        return $phpWord;
    }

    /**
     * DOKUMEN 4: Laporan Cash Advance Menggantung / Outstanding (Finance, Direktur, Super Admin).
     * Menggunakan A4 Landscape (15.137 twips) agar seluruh kolom tanggal & nominal muat 1 baris rapi.
     */
    public function buildOutstandingCA(Collection $outstandingCAs, ?User $printedBy = null): PhpWord
    {
        $phpWord = $this->createDocument();
        [$section, $contentWidth] = $this->addConfiguredSection(
            $phpWord,
            'PT Technodrives Indonesia — Laporan Cash Advance Menggantung (Outstanding)',
            'landscape'
        );

        $this->addLetterhead(
            $section,
            $contentWidth,
            "DAFTAR CASH ADVANCE MENGGANTUNG\n(OUTSTANDING CA)",
            'Sistem Pengendalian Internal & Kas Operasional',
            'Posisi: '.now('Asia/Jakarta')->format('d/m/Y'),
            $printedBy,
            'Total Menggantung: '.$outstandingCAs->count().' CA'
        );

        $totalKasMenggantung = $outstandingCAs->sum->current_balance;
        $needSettlementCount = $outstandingCAs->where('status', 'NEED_SETTLEMENT')->count();
        $overdueCount = $outstandingCAs->filter->is_overdue->count();

        $this->addSummaryCardGrid($section, $contentWidth, [
            ['label' => 'TOTAL KAS MENGGANTUNG', 'value' => $this->formatRupiah((float) $totalKasMenggantung), 'color' => self::COLOR_NAVY, 'bg' => self::COLOR_SURFACE],
            ['label' => 'PENYELESAIAN KAS (NEED SETTLEMENT)', 'value' => $needSettlementCount.' Proyek', 'color' => self::COLOR_AMBER_TEXT, 'bg' => self::COLOR_AMBER_BG],
            ['label' => 'LEWAT JATUH TEMPO (OVERDUE)', 'value' => $overdueCount.' CA', 'color' => $overdueCount > 0 ? self::COLOR_ROSE : self::COLOR_EMERALD, 'bg' => self::COLOR_SURFACE],
        ]);

        $this->addSectionHeading($section, 'DAFTAR RINCIAN CASH ADVANCE BELUM DITUTUP');

        // Total lebar = 15.137 twips
        $colWidths = [
            'no' => 1600,
            'emp' => 2350,
            'proj' => 3687,
            'disbursed' => 1300,
            'due' => 1350,
            'remain' => 1350,
            'initial' => 1750,
            'balance' => 1750,
        ];

        $table = $this->createDataTable($section, $contentWidth, [
            [$colWidths['no'], 'NO. CA', Jc::START],
            [$colWidths['emp'], 'KARYAWAN', Jc::START],
            [$colWidths['proj'], 'PROYEK', Jc::START],
            [$colWidths['disbursed'], 'TGL CAIR', Jc::CENTER],
            [$colWidths['due'], 'JATUH TEMPO', Jc::CENTER],
            [$colWidths['remain'], 'SISA WAKTU', Jc::CENTER],
            [$colWidths['initial'], 'CA AWAL', Jc::END],
            [$colWidths['balance'], 'SISA SALDO', Jc::END],
        ]);

        if ($outstandingCAs->isEmpty()) {
            $this->addEmptyTableRow($table, $contentWidth, 8, 'Semua Cash Advance dalam kondisi lunas (tidak ada yang menggantung).');
        } else {
            foreach ($outstandingCAs as $idx => $ca) {
                $bg = $ca->is_overdue ? 'FFF1F2' : ($idx % 2 === 1 ? self::COLOR_SURFACE : 'FFFFFF');
                $table->addRow(null, ['cantSplit' => true]);

                $table->addCell($colWidths['no'], ['bgColor' => $bg, 'valign' => VerticalJc::CENTER])
                    ->addText($ca->ca_number, ['size' => 8.5, 'bold' => true, 'color' => self::COLOR_NAVY, 'name' => 'Consolas']);

                $empCell = $table->addCell($colWidths['emp'], ['bgColor' => $bg, 'valign' => VerticalJc::CENTER]);
                $empCell->addText($ca->user?->name ?? '-', ['size' => 8.5, 'bold' => true, 'color' => self::COLOR_INK], ['spaceAfter' => 15]);
                $empCell->addText($ca->user?->department ?: '-', ['size' => 7.5, 'color' => self::COLOR_MUTED]);

                $projCell = $table->addCell($colWidths['proj'], ['bgColor' => $bg, 'valign' => VerticalJc::CENTER]);
                $projCell->addText($ca->project_name, ['size' => 8.5, 'bold' => true, 'color' => self::COLOR_INK], ['spaceAfter' => 15, 'lineHeight' => self::LINE_HEIGHT_COMPACT]);
                $projCell->addText($ca->project_code ?: '-', ['size' => 7.5, 'color' => self::COLOR_MUTED, 'name' => 'Consolas']);

                $table->addCell($colWidths['disbursed'], ['bgColor' => $bg, 'valign' => VerticalJc::CENTER])
                    ->addText($ca->disbursed_at ? $ca->disbursed_at->format('d/m/Y') : '-', ['size' => 8.5, 'color' => self::COLOR_BODY], ['alignment' => Jc::CENTER]);

                $table->addCell($colWidths['due'], ['bgColor' => $bg, 'valign' => VerticalJc::CENTER])
                    ->addText($ca->due_date ? $ca->due_date->format('d/m/Y') : '-', ['size' => 8.5, 'color' => self::COLOR_BODY], ['alignment' => Jc::CENTER]);

                if (in_array($ca->status, ['ACTIVE', 'NEED_SETTLEMENT'], true)) {
                    $remText = $ca->is_overdue ? "{$ca->days_remaining} hr (OVERDUE)" : "{$ca->days_remaining} hr";
                    $remColor = $ca->is_overdue ? self::COLOR_ROSE : ($ca->days_remaining <= 7 ? self::COLOR_AMBER_TEXT : self::COLOR_INK);
                } else {
                    $remText = '-';
                    $remColor = self::COLOR_MUTED;
                }
                $table->addCell($colWidths['remain'], ['bgColor' => $bg, 'valign' => VerticalJc::CENTER])
                    ->addText($remText, ['size' => 8, 'bold' => true, 'color' => $remColor], ['alignment' => Jc::CENTER]);

                $table->addCell($colWidths['initial'], ['bgColor' => $bg, 'valign' => VerticalJc::CENTER])
                    ->addText($this->formatRupiah((float) ($ca->approved_amount ?: $ca->requested_amount)), ['size' => 8.5, 'color' => self::COLOR_BODY, 'name' => 'Consolas'], ['alignment' => Jc::END]);

                $table->addCell($colWidths['balance'], ['bgColor' => $bg, 'valign' => VerticalJc::CENTER])
                    ->addText($this->formatRupiah((float) $ca->current_balance), ['size' => 8.5, 'bold' => true, 'color' => self::COLOR_NAVY, 'name' => 'Consolas'], ['alignment' => Jc::END]);
            }
        }

        return $phpWord;
    }

    /**
     * DOKUMEN 5: Laporan Rekapitulasi Kepatuhan & Performa Karyawan (Finance, Direktur, Super Admin).
     * Menggunakan A4 Landscape (15.137 twips) agar metrik kepatuhan & nominal tersaji lega.
     */
    public function buildRekapKaryawan(Collection $employees, ?User $printedBy = null): PhpWord
    {
        $phpWord = $this->createDocument();
        [$section, $contentWidth] = $this->addConfiguredSection(
            $phpWord,
            'PT Technodrives Indonesia — Rekapitulasi Kepatuhan Karyawan',
            'landscape'
        );

        $this->addLetterhead(
            $section,
            $contentWidth,
            "REKAPITULASI KEPATUHAN &\nKETERLAMBATAN PER KARYAWAN",
            'Departemen SDM & Finance - Evaluasi Kepatuhan Operasional',
            'Posisi: '.now('Asia/Jakarta')->format('d/m/Y'),
            $printedBy,
            'Total Personil: '.$employees->count().' Karyawan'
        );

        $this->addSectionHeading($section, 'MATRIKS KEPATUHAN OPERASIONAL KARYAWAN');

        // Total lebar = 15.137 twips
        $colWidths = [
            'name' => 3000,
            'dept' => 2337,
            'total_ca' => 1100,
            'total_val' => 2200,
            'late_exp' => 1700,
            'late_ref' => 1700,
            'active' => 1400,
            'overdue' => 1700,
        ];

        $table = $this->createDataTable($section, $contentWidth, [
            [$colWidths['name'], 'NAMA KARYAWAN', Jc::START],
            [$colWidths['dept'], 'DEPARTEMEN', Jc::START],
            [$colWidths['total_ca'], 'TOTAL CA', Jc::CENTER],
            [$colWidths['total_val'], 'TOTAL NILAI CA', Jc::END],
            [$colWidths['late_exp'], 'TELAT CATAT (>1 HR)', Jc::CENTER],
            [$colWidths['late_ref'], 'TELAT REFUND (>3 HR)', Jc::CENTER],
            [$colWidths['active'], 'CA AKTIF', Jc::CENTER],
            [$colWidths['overdue'], 'CA OVERDUE', Jc::CENTER],
        ]);

        if ($employees->isEmpty()) {
            $this->addEmptyTableRow($table, $contentWidth, 8, 'Tidak ada data karyawan.');
        } else {
            foreach ($employees as $idx => $row) {
                $emp = $row['user'];
                $hasRisk = ($row['late_expense_count'] > 2 || $row['overdue_count'] > 0);
                $bg = $hasRisk ? self::COLOR_AMBER_BG : ($idx % 2 === 1 ? self::COLOR_SURFACE : 'FFFFFF');

                $table->addRow(null, ['cantSplit' => true]);

                $nameCell = $table->addCell($colWidths['name'], ['bgColor' => $bg, 'valign' => VerticalJc::CENTER]);
                $nameCell->addText($emp->name, ['size' => 8.5, 'bold' => true, 'color' => self::COLOR_NAVY], ['spaceAfter' => 15]);
                $nameCell->addText($emp->email, ['size' => 7.5, 'color' => self::COLOR_MUTED, 'name' => 'Consolas']);

                $table->addCell($colWidths['dept'], ['bgColor' => $bg, 'valign' => VerticalJc::CENTER])
                    ->addText($emp->department ?: '-', ['size' => 8.5, 'color' => self::COLOR_BODY], ['lineHeight' => self::LINE_HEIGHT_COMPACT]);

                $table->addCell($colWidths['total_ca'], ['bgColor' => $bg, 'valign' => VerticalJc::CENTER])
                    ->addText((string) $row['total_ca'], ['size' => 8.5, 'bold' => true, 'color' => self::COLOR_INK, 'name' => 'Consolas'], ['alignment' => Jc::CENTER]);

                $table->addCell($colWidths['total_val'], ['bgColor' => $bg, 'valign' => VerticalJc::CENTER])
                    ->addText($this->formatRupiah((float) $row['total_nominal']), ['size' => 8.5, 'bold' => true, 'color' => self::COLOR_INK, 'name' => 'Consolas'], ['alignment' => Jc::END]);

                $lateExpText = $row['late_expense_count'] > 0 ? "{$row['late_expense_count']} kali" : '0 (Tertib)';
                $lateExpColor = $row['late_expense_count'] > 0 ? self::COLOR_ROSE : self::COLOR_EMERALD;
                $table->addCell($colWidths['late_exp'], ['bgColor' => $bg, 'valign' => VerticalJc::CENTER])
                    ->addText($lateExpText, ['size' => 8, 'bold' => true, 'color' => $lateExpColor], ['alignment' => Jc::CENTER]);

                $lateRefText = $row['late_refund_count'] > 0 ? "{$row['late_refund_count']} kali" : '0 (Tertib)';
                $lateRefColor = $row['late_refund_count'] > 0 ? self::COLOR_AMBER_TEXT : self::COLOR_EMERALD;
                $table->addCell($colWidths['late_ref'], ['bgColor' => $bg, 'valign' => VerticalJc::CENTER])
                    ->addText($lateRefText, ['size' => 8, 'bold' => true, 'color' => $lateRefColor], ['alignment' => Jc::CENTER]);

                $table->addCell($colWidths['active'], ['bgColor' => $bg, 'valign' => VerticalJc::CENTER])
                    ->addText($row['active_count'].' CA', ['size' => 8.5, 'bold' => true, 'color' => self::COLOR_NAVY, 'name' => 'Consolas'], ['alignment' => Jc::CENTER]);

                $overdueText = $row['overdue_count'] > 0 ? "{$row['overdue_count']} OVERDUE" : '-';
                $overdueColor = $row['overdue_count'] > 0 ? self::COLOR_ROSE : self::COLOR_MUTED;
                $table->addCell($colWidths['overdue'], ['bgColor' => $bg, 'valign' => VerticalJc::CENTER])
                    ->addText($overdueText, ['size' => 8, 'bold' => $row['overdue_count'] > 0, 'color' => $overdueColor], ['alignment' => Jc::CENTER]);
            }
        }

        return $phpWord;
    }

    /**
     * Mengalirkan hasil PhpWord sebagai unduhan .docx ke browser (tanpa meninggalkan file sampah).
     */
    public function streamDownload(PhpWord $phpWord, string $fileName): StreamedResponse
    {
        return response()->streamDownload(function () use ($phpWord) {
            $writer = IOFactory::createWriter($phpWord, 'Word2007');
            $writer->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    /**
     * Membuat grid kartu ringkasan horizontal dengan lebar kolom seragam sesuai lebar konten.
     *
     * @param  array<int, array{label: string, value: string, color: string, bg: string}>  $cards
     */
    private function addSummaryCardGrid(Section $section, int $contentWidth, array $cards): void
    {
        $count = max(1, count($cards));
        $colWidth = (int) floor($contentWidth / $count);

        $table = $section->addTable([
            'width' => $contentWidth,
            'unit' => TblWidth::TWIP,
            'layout' => TableStyle::LAYOUT_FIXED,
            'borderSize' => 4,
            'borderColor' => self::COLOR_BORDER,
            'borderInsideVSize' => 4,
            'borderInsideVColor' => self::COLOR_BORDER,
            'cellMarginTop' => 90,
            'cellMarginBottom' => 90,
            'cellMarginLeft' => 80,
            'cellMarginRight' => 80,
        ]);
        $table->addRow(null, ['cantSplit' => true]);

        foreach ($cards as $index => $card) {
            $width = ($index === $count - 1)
                ? $contentWidth - ($colWidth * ($count - 1))
                : $colWidth;

            $cell = $table->addCell($width, ['bgColor' => $card['bg'], 'valign' => VerticalJc::CENTER]);
            $cell->addText(
                $card['label'],
                ['size' => 7.5, 'bold' => true, 'color' => self::COLOR_MUTED],
                ['alignment' => Jc::CENTER, 'spaceBefore' => 0, 'spaceAfter' => 30]
            );
            $cell->addText(
                $card['value'],
                ['size' => 9.5, 'bold' => true, 'color' => $card['color'], 'name' => 'Consolas'],
                ['alignment' => Jc::CENTER, 'spaceBefore' => 0, 'spaceAfter' => 0]
            );
        }
    }

    /**
     * Membuat tabel data standar dengan header navy yang otomatis berulang di setiap halaman.
     *
     * @param  array<int, array{0: int, 1: string, 2: string}>  $headers
     */
    private function createDataTable(Section $section, int $contentWidth, array $headers): Table
    {
        $table = $section->addTable([
            'width' => $contentWidth,
            'unit' => TblWidth::TWIP,
            'layout' => TableStyle::LAYOUT_FIXED,
            'borderSize' => 4,
            'borderColor' => self::COLOR_BORDER,
            'borderInsideHSize' => 4,
            'borderInsideHColor' => 'E2E8F0',
            'borderInsideVSize' => 4,
            'borderInsideVColor' => 'E2E8F0',
            'cellMarginTop' => 85,
            'cellMarginBottom' => 85,
            'cellMarginLeft' => 90,
            'cellMarginRight' => 90,
        ]);

        $table->addRow(null, ['tblHeader' => true, 'cantSplit' => true]);
        foreach ($headers as [$width, $label, $align]) {
            $table->addCell($width, ['bgColor' => self::COLOR_NAVY, 'valign' => VerticalJc::CENTER])
                ->addText(
                    $label,
                    ['size' => 8, 'bold' => true, 'color' => 'FFFFFF'],
                    ['alignment' => $align, 'spaceBefore' => 0, 'spaceAfter' => 0]
                );
        }

        return $table;
    }

    private function addEmptyTableRow(Table $table, int $contentWidth, int $colSpan, string $message): void
    {
        $table->addRow(null, ['cantSplit' => true]);
        $table->addCell($contentWidth, ['gridSpan' => $colSpan, 'bgColor' => 'FFFFFF'])
            ->addText(
                $message,
                ['size' => 9, 'italic' => true, 'color' => self::COLOR_MUTED],
                ['alignment' => Jc::CENTER, 'spaceBefore' => 60, 'spaceAfter' => 60]
            );
    }

    /**
     * Menambahkan jarak vertikal presisi antar blok tabel (menghindari tinggi baris kosong default).
     */
    private function addVerticalSpacer(Section $section, int $twips): void
    {
        $section->addText(
            '',
            ['size' => 1],
            ['spaceBefore' => 0, 'spaceAfter' => min($twips, 80), 'lineHeight' => 1.0]
        );
    }

    /**
     * Helper blok label-nilai vertikal dengan hierarki jarak yang konsisten.
     */
    private function addLabelValueBlock(
        Cell $cell,
        string $label,
        string $value,
        ?string $subValue = null
    ): void {
        $cell->addText(
            $label,
            ['size' => 7.5, 'bold' => true, 'color' => self::COLOR_MUTED],
            ['spaceBefore' => 0, 'spaceAfter' => 30]
        );
        $cell->addText(
            $value,
            ['size' => 9.5, 'bold' => true, 'color' => self::COLOR_INK],
            ['spaceBefore' => 0, 'spaceAfter' => $subValue ? 20 : 0, 'lineHeight' => 1.15]
        );
        if ($subValue !== null) {
            $cell->addText(
                $subValue,
                ['size' => 8, 'color' => self::COLOR_MUTED],
                ['spaceBefore' => 0, 'spaceAfter' => 0, 'lineHeight' => 1.15]
            );
        }
    }

    /**
     * Menambahkan bagian Lampiran Struk Pengeluaran (gambar/dokumen) pada Laporan Rincian CA.
     */
    private function addExpenseAttachmentsSection(Section $section, int $contentWidth, Collection $expenses): void
    {
        $expensesWithAttachments = $expenses->filter(fn ($exp) => $exp->attachments && $exp->attachments->isNotEmpty());
        if ($expensesWithAttachments->isEmpty()) {
            return;
        }

        $this->addSectionHeading($section, 'LAMPIRAN STRUK PENGELUARAN');

        $attTable = $section->addTable([
            'width' => $contentWidth,
            'unit' => TblWidth::TWIP,
            'layout' => TableStyle::LAYOUT_FIXED,
            'borderSize' => 4,
            'borderColor' => self::COLOR_BORDER,
            'cellMarginTop' => 60,
            'cellMarginBottom' => 60,
            'cellMarginLeft' => self::CELL_PAD_X,
            'cellMarginRight' => self::CELL_PAD_X,
        ]);

        foreach ($expenses as $idx => $exp) {
            if (! $exp->attachments || $exp->attachments->isEmpty()) {
                continue;
            }

            $dateStr = $exp->transaction_date ? $exp->transaction_date->format('d/m/Y') : '-';
            $amountStr = $this->formatRupiah((float) $exp->amount);

            $attTable->addRow();
            $cell = $attTable->addCell($contentWidth, ['bgColor' => 'FFFFFF']);
            $cell->addText(
                '#'.($idx + 1)." — {$dateStr} | {$exp->description}".($exp->vendor_name ? " ({$exp->vendor_name})" : '')." — {$amountStr}",
                ['size' => 8.5, 'bold' => true, 'color' => self::COLOR_NAVY],
                ['spaceBefore' => 0, 'spaceAfter' => 40]
            );

            foreach ($exp->attachments as $att) {
                $rawPath = ltrim((string) $att->file_path, '/');
                if (str_starts_with($rawPath, 'public/')) {
                    $rawPath = substr($rawPath, 7);
                }
                if (str_starts_with($rawPath, 'storage/')) {
                    $rawPath = substr($rawPath, 8);
                }

                $fullPath = storage_path('app/public/'.$rawPath);
                $ext = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
                $isImage = in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'bmp'], true);

                if ($isImage && is_file($fullPath)) {
                    try {
                        $cell->addImage($fullPath, [
                            'width' => 180,
                            'wrappingStyle' => 'inline',
                        ]);
                        $cell->addText(
                            $att->file_name ?: basename($fullPath),
                            ['size' => 7.5, 'color' => self::COLOR_MUTED],
                            ['spaceBefore' => 15, 'spaceAfter' => 40]
                        );

                        continue;
                    } catch (\Throwable $e) {
                        // Fallback ke teks nama file jika gambar tidak dapat dirender PhpWord
                    }
                }

                $cell->addText(
                    'Lampiran Dokumen: '.($att->file_name ?: basename($rawPath)),
                    ['size' => 8, 'italic' => true, 'color' => self::COLOR_BODY],
                    ['spaceBefore' => 20, 'spaceAfter' => 40]
                );
            }
        }
    }

    /**
     * Helper blok tanda tangan multi-kolom (2 atau 3 kolom) dengan ruang tanda tangan presisi.
     *
     * @param  array<int, array{role_header: string, name: string, title: string}>  $signers
     */
    private function addSignatureBlock(Section $section, int $contentWidth, array $signers): void
    {
        $count = max(1, count($signers));
        $colWidth = (int) floor($contentWidth / $count);

        $sigTable = $section->addTable([
            'width' => $contentWidth,
            'unit' => TblWidth::TWIP,
            'layout' => TableStyle::LAYOUT_FIXED,
            'alignment' => JcTable::CENTER,
            'borderTopSize' => 8,
            'borderTopColor' => self::COLOR_BORDER,
            'cellMarginTop' => 140,
            'cellMarginBottom' => 60,
            'cellMarginLeft' => 100,
            'cellMarginRight' => 100,
        ]);

        $sigTable->addRow(null, ['cantSplit' => true]);

        foreach ($signers as $index => $signer) {
            $width = ($index === $count - 1)
                ? $contentWidth - ($colWidth * ($count - 1))
                : $colWidth;

            $cell = $sigTable->addCell($width, ['valign' => VerticalJc::TOP]);

            // Ruang 24 pt (480 twips) untuk tanda tangan fisik
            $cell->addText(
                $signer['role_header'],
                ['size' => 8.5, 'color' => self::COLOR_BODY],
                ['alignment' => Jc::CENTER, 'spaceBefore' => 0, 'spaceAfter' => 480]
            );
            $cell->addText(
                $signer['name'],
                ['size' => 9, 'bold' => true, 'underline' => 'single', 'color' => self::COLOR_INK],
                ['alignment' => Jc::CENTER, 'spaceBefore' => 0, 'spaceAfter' => 25]
            );
            $cell->addText(
                $signer['title'],
                ['size' => 8, 'color' => self::COLOR_MUTED],
                ['alignment' => Jc::CENTER, 'spaceBefore' => 0, 'spaceAfter' => 0]
            );
        }
    }

    private function formatRupiah(float $amount): string
    {
        return 'Rp '.number_format($amount, 0, ',', '.');
    }

    private function formatCaStatus(CashAdvance $ca): string
    {
        return match ($ca->status) {
            'PENDING_APPROVAL' => $ca->approved_by ? 'Disetujui • Menunggu Pencairan' : 'Menunggu Persetujuan',
            'REJECTED' => 'Ditolak',
            'ACTIVE' => 'Aktif (Berjalan)',
            'NEED_SETTLEMENT' => 'Penyelesaian Kas',
            'PENDING_VERIFICATION' => 'Verifikasi Akhir',
            'CLOSED' => 'Selesai',
            default => (string) $ca->status,
        };
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function formatExpenseStatus(string $status): array
    {
        return match ($status) {
            'VALID' => ['Sah', self::COLOR_EMERALD],
            'PENDING' => ['Menunggu', self::COLOR_AMBER_TEXT],
            'NEEDS_REVISION' => ['Perbaikan', self::COLOR_ORANGE],
            'REJECTED' => ['Ditolak', self::COLOR_ROSE],
            'VOID' => ['Dibatalkan', self::COLOR_MUTED],
            default => [$status, self::COLOR_BODY],
        };
    }
}
