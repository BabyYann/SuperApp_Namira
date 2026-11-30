<?php

namespace App\Modules\Quran\Services;

use App\Modules\Quran\Models\QuranRubricItem;

/**
 * Multi-layer deterministic pedagogical note generator for Program Al-Qur'an Metode Ummi.
 *
 * Analyzes:
 *  1. Exact grade presence signature (all 15 non-empty subsets of A/B/C/D -> 26 profiles)
 *  2. Grade dominance ratios & weighted Ummi GPA index (A=4, B=3, C=2, D=1)
 *  3. Per-category mastery & Reading (Materi Pokok) vs Memorization (Hafalan) asymmetry
 *  4. Bottleneck item spotlighting (specific 1-2 lagging items or categories)
 *  5. Ummi stage context (Jilid 1-3, Jilid 4-6, Al-Qur'an/Tajwid/Ghorib, Munaqosyah, Tahfidz)
 *  6. Deterministic anti-monotony variation seeded per student + level + semester + variant index
 *
 * Kept strictly synchronized with resources/js/Utils/quranAutoNote.js.
 */
class QuranAutoNoteService
{
    public const MAX_AUTO_LENGTH = 300;

    private const GRADE_POINTS = [
        'A' => 4,
        'B' => 3,
        'C' => 2,
        'D' => 1,
    ];

    private const CATEGORY_LABELS = [
        QuranRubricItem::CATEGORY_MATERI => 'Materi Pokok',
        QuranRubricItem::CATEGORY_SURAH => 'Surah Pendek',
        QuranRubricItem::CATEGORY_HADIST => 'Hafalan Hadits',
        QuranRubricItem::CATEGORY_DOA => 'Doa Harian',
        QuranRubricItem::CATEGORY_NIAT_SHOLAT => 'Niat Sholat & Bersuci',
        QuranRubricItem::CATEGORY_BACAAN_SHOLAT => 'Bacaan Sholat',
    ];

    private const HAFALAN_CATEGORIES = [
        QuranRubricItem::CATEGORY_SURAH,
        QuranRubricItem::CATEGORY_HADIST,
        QuranRubricItem::CATEGORY_DOA,
        QuranRubricItem::CATEGORY_NIAT_SHOLAT,
        QuranRubricItem::CATEGORY_BACAAN_SHOLAT,
    ];

    /**
     * Generate a complete pedagogical teacher note from scored rubric entries.
     *
     * @param  array<int|string, array{title?: string, category?: string, grade?: string}>  $items
     * @param  array{
     *     student_id?: int|string,
     *     level_id?: int|string|null,
     *     level_name?: string|null,
     *     semester?: string|null,
     *     total_rubrics?: int|null,
     *     variant?: int|null
     * }  $context
     * @return array{
     *     note: string,
     *     profile: string,
     *     profile_label: string,
     *     stage: string,
     *     stats: array{total: int, A: int, B: int, C: int, D: int, avg: float}
     * }
     */
    public function analyzeAndGenerate(array $items, array $context = []): array
    {
        $scored = [];
        $counts = ['A' => 0, 'B' => 0, 'C' => 0, 'D' => 0];
        $byCategory = [];

        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $grade = strtoupper(trim((string) ($item['grade'] ?? '')));
            if (!isset(self::GRADE_POINTS[$grade])) {
                continue;
            }

            $category = (string) ($item['category'] ?? QuranRubricItem::CATEGORY_MATERI);
            $title = trim((string) ($item['title'] ?? ''));
            $points = self::GRADE_POINTS[$grade];

            $entry = [
                'title' => $title,
                'category' => $category,
                'grade' => $grade,
                'points' => $points,
            ];

            $scored[] = $entry;
            $counts[$grade]++;

            if (!isset($byCategory[$category])) {
                $byCategory[$category] = [
                    'category' => $category,
                    'label' => $this->categoryLabel($category, (string) ($context['level_name'] ?? '')),
                    'items' => [],
                    'sum' => 0,
                    'count' => 0,
                    'counts' => ['A' => 0, 'B' => 0, 'C' => 0, 'D' => 0],
                ];
            }
            $byCategory[$category]['items'][] = $entry;
            $byCategory[$category]['sum'] += $points;
            $byCategory[$category]['count']++;
            $byCategory[$category]['counts'][$grade]++;
        }

        $total = count($scored);
        if ($total === 0) {
            return [
                'note' => '',
                'profile' => 'EMPTY',
                'profile_label' => 'Belum Dinilai',
                'stage' => $this->detectStage((string) ($context['level_name'] ?? '')),
                'stats' => ['total' => 0, 'A' => 0, 'B' => 0, 'C' => 0, 'D' => 0, 'avg' => 0.0],
            ];
        }

        $sumPoints = ($counts['A'] * 4) + ($counts['B'] * 3) + ($counts['C'] * 2) + ($counts['D'] * 1);
        $avg = round($sumPoints / $total, 2);

        $pctA = $counts['A'] / $total;
        $pctB = $counts['B'] / $total;
        $pctC = $counts['C'] / $total;
        $pctD = $counts['D'] / $total;

        $levelName = trim((string) ($context['level_name'] ?? ''));
        $stage = $this->detectStage($levelName);
        $stageContext = $this->stageDescriptors($stage, $levelName);

        // Compute per-category averages
        foreach ($byCategory as $catKey => $catData) {
            $byCategory[$catKey]['avg'] = round($catData['sum'] / $catData['count'], 2);
        }

        // Reading (Materi Pokok) vs Memorization (Hafalan) asymmetry
        $materiStats = $byCategory[QuranRubricItem::CATEGORY_MATERI] ?? null;
        $hafalanSum = 0;
        $hafalanCount = 0;
        foreach (self::HAFALAN_CATEGORIES as $hCat) {
            if (isset($byCategory[$hCat])) {
                $hafalanSum += $byCategory[$hCat]['sum'];
                $hafalanCount += $byCategory[$hCat]['count'];
            }
        }
        $hafalanAvg = $hafalanCount > 0 ? round($hafalanSum / $hafalanCount, 2) : null;
        $materiAvg = $materiStats ? $materiStats['avg'] : null;

        $asymmetry = 'balanced';
        if ($materiAvg !== null && $hafalanAvg !== null) {
            if ($materiAvg >= 3.45 && $hafalanAvg <= 2.65 && ($materiAvg - $hafalanAvg) >= 0.7) {
                $asymmetry = 'materi_strong_hafalan_lag';
            } elseif ($hafalanAvg >= 3.45 && $materiAvg <= 2.65 && ($hafalanAvg - $materiAvg) >= 0.7) {
                $asymmetry = 'hafalan_strong_materi_lag';
            }
        }

        // Resolve exact pedagogical profile across all 15 non-empty A/B/C/D bitmasks
        [$profile, $profileLabel] = $this->resolveProfile($counts, $total, $avg, $pctA, $pctB, $pctC, $pctD);

        // Identify strongest and lagging categories/items
        $strongText = $this->describeFocusArea($scored, $byCategory, ['A'], $levelName, 'strong');
        if ($strongText === '') {
            $strongText = $this->describeFocusArea($scored, $byCategory, ['B'], $levelName, 'strong');
        }

        $weakBText = $this->dedupeWeakLabel($this->describeFocusArea($scored, $byCategory, ['B'], $levelName, 'weak'), $strongText, 'beberapa materi bernilai B');
        $weakCText = $this->dedupeWeakLabel($this->describeFocusArea($scored, $byCategory, ['C'], $levelName, 'weak'), $strongText, 'beberapa materi yang masih perlu latihan');
        $weakDText = $this->dedupeWeakLabel($this->describeFocusArea($scored, $byCategory, ['D'], $levelName, 'weak'), $strongText, 'beberapa materi yang membutuhkan bimbingan khusus');
        $weakCDText = $this->dedupeWeakLabel($this->describeFocusArea($scored, $byCategory, ['D', 'C'], $levelName, 'weak'), $strongText, 'beberapa materi yang masih perlu pendampingan');

        $singleItemLabel = $total === 1 ? $this->formatItemLabel($scored[0]['title'], $scored[0]['category'], $levelName) : '';

        $seed = $this->computeSeed(
            (string) ($context['student_id'] ?? '0'),
            (string) ($context['level_id'] ?? '0'),
            (string) ($context['semester'] ?? 'ganjil'),
            $profile,
            (int) ($context['variant'] ?? 0)
        );

        $note = $this->composeNote(
            profile: $profile,
            stage: $stage,
            stageContext: $stageContext,
            asymmetry: $asymmetry,
            strongText: $strongText,
            weakBText: $weakBText,
            weakCText: $weakCText,
            weakDText: $weakDText,
            weakCDText: $weakCDText,
            singleItemLabel: $singleItemLabel,
            seed: $seed,
            counts: $counts,
            total: $total
        );

        return [
            'note' => $note,
            'profile' => $profile,
            'profile_label' => $profileLabel,
            'stage' => $stage,
            'stats' => [
                'total' => $total,
                'A' => $counts['A'],
                'B' => $counts['B'],
                'C' => $counts['C'],
                'D' => $counts['D'],
                'avg' => $avg,
            ],
        ];
    }

    /**
     * Convenience wrapper returning just the note string.
     */
    public function generate(array $items, array $context = []): string
    {
        return $this->analyzeAndGenerate($items, $context)['note'];
    }

    /**
     * Map any combination of A/B/C/D counts into 26 pedagogically meaningful profiles.
     *
     * @return array{0: string, 1: string}
     */
    private function resolveProfile(array $c, int $total, float $avg, float $pctA, float $pctB, float $pctC, float $pctD): array
    {
        $hasA = $c['A'] > 0;
        $hasB = $c['B'] > 0;
        $hasC = $c['C'] > 0;
        $hasD = $c['D'] > 0;

        $mask = ($hasA ? 'A' : '') . ($hasB ? 'B' : '') . ($hasC ? 'C' : '') . ($hasD ? 'D' : '');

        if ($total === 1) {
            return match ($mask) {
                'A' => ['SINGLE_A', 'Sangat Lancar (A)'],
                'B' => ['SINGLE_B', 'Lancar (B)'],
                'C' => ['SINGLE_C', 'Perlu Latihan (C)'],
                default => ['SINGLE_D', 'Perlu Pendampingan (D)'],
            };
        }

        return match ($mask) {
            'A' => ['ALL_A', 'Semua A · Mumtaz'],
            'B' => ['ALL_B', 'Semua B · Lancar Stabil'],
            'C' => ['ALL_C', 'Semua C · Perlu Penguatan'],
            'D' => ['ALL_D', 'Semua D · Pendampingan Intensif'],

            'AB' => $pctA >= 0.65
                ? ['AB_DOM_A', 'Dominan A + B']
                : ($pctA >= 0.35
                    ? ['AB_BALANCED', 'Seimbang A & B']
                    : ['AB_DOM_B', 'Dominan B + A']),

            'AC' => $pctA >= 0.50
                ? ['AC_DOM_A', 'Dominan A + C']
                : ['AC_DOM_C', 'Kombinasi A & C'],

            'AD' => ['AD_POLARIZED', 'Kontras A & D'],

            'BC' => $pctB >= 0.55
                ? ['BC_DOM_B', 'Dominan B + C']
                : ['BC_DOM_C', 'Dominan C + B'],

            'BD' => ['BD_MIX', 'Kombinasi B & D'],

            'CD' => $pctC >= 0.50
                ? ['CD_DOM_C', 'Dominan C + D']
                : ['CD_DOM_D', 'Dominan D + C'],

            'ABC' => $avg >= 3.25
                ? ['ABC_HIGH', 'Kombinasi A, B, C · Baik']
                : ['ABC_MID', 'Kombinasi A, B, C · Berkembang'],

            'ABD' => ['ABD_MIX', 'Kombinasi A, B, D'],
            'ACD' => ['ACD_MIX', 'Kombinasi A, C, D'],

            'BCD' => $avg >= 2.25
                ? ['BCD_MID', 'Kombinasi B, C, D · Cukup']
                : ['BCD_LOW', 'Kombinasi B, C, D · Pendampingan'],

            'ABCD' => $avg >= 2.75
                ? ['ABCD_HIGH', 'Lengkap A-D · Berpotensi']
                : ['ABCD_LOW', 'Lengkap A-D · Bimbingan Menyeluruh'],

            default => ['ALL_B', 'Lancar'],
        };
    }

    private function detectStage(string $levelName): string
    {
        $low = strtolower(trim($levelName));
        if ($low === '' || $low === '-') {
            return 'umum';
        }
        if (str_contains($low, 'tahfidz') || str_contains($low, 'tahfizh')) {
            return 'tahfidz';
        }
        if (str_contains($low, 'munaqos')) {
            return 'munaqosyah';
        }
        if (str_contains($low, 'tajwid') || str_contains($low, 'ghorib') || str_contains($low, 'qur')) {
            return 'alquran';
        }
        if (preg_match('/jilid\s*[456]/', $low)) {
            return 'menengah';
        }
        if (preg_match('/jilid\s*[123]/', $low)) {
            return 'dasar';
        }

        return 'umum';
    }

    /**
     * @return array{levelPhrase: string, nextStep: string, homeAdvice: string}
     */
    private function stageDescriptors(string $stage, string $levelName): array
    {
        $cleanLevel = ($levelName !== '' && $levelName !== '-') ? $levelName : "Al-Qur'an";

        return match ($stage) {
            'dasar' => [
                'levelPhrase' => "pembelajaran {$cleanLevel}",
                'nextStep' => 'siap melangkah ke jilid berikutnya',
                'homeAdvice' => 'latihan membaca rutin di rumah bersama orang tua',
            ],
            'menengah' => [
                'levelPhrase' => "pembelajaran {$cleanLevel}",
                'nextStep' => "semakin siap menuju tahap Al-Qur'an",
                'homeAdvice' => 'latihan ketelitian bacaan dan tajwid secara rutin di rumah',
            ],
            'alquran' => [
                'levelPhrase' => "tahap {$cleanLevel}",
                'nextStep' => 'semakin mantap dalam tartil dan fashohah',
                'homeAdvice' => 'pembiasaan tilawah tartil dan muroja\'ah harian di rumah',
            ],
            'munaqosyah' => [
                'levelPhrase' => "persiapan {$cleanLevel}",
                'nextStep' => 'semakin siap menghadapi evaluasi munaqosyah',
                'homeAdvice' => 'muroja\'ah intensif dan latihan tartil setiap hari',
            ],
            'tahfidz' => [
                'levelPhrase' => "program {$cleanLevel}",
                'nextStep' => 'semakin mutqin dalam menjaga dan menambah hafalan',
                'homeAdvice' => 'muroja\'ah hafalan secara istiqomah bersama orang tua di rumah',
            ],
            default => [
                'levelPhrase' => "pembelajaran {$cleanLevel}",
                'nextStep' => 'terus meningkat di tahap berikutnya',
                'homeAdvice' => 'latihan membaca dan muroja\'ah rutin di rumah',
            ],
        };
    }

    private function categoryLabel(string $category, string $levelName = ''): string
    {
        if ($category === QuranRubricItem::CATEGORY_SURAH && str_contains(strtolower($levelName), 'tahfidz')) {
            return 'Hafalan Al-Qur\'an';
        }

        return self::CATEGORY_LABELS[$category] ?? 'Materi Al-Qur\'an';
    }

    /**
     * Format a rubric item into a concise, natural Indonesian phrase.
     */
    private function formatItemLabel(string $title, string $category, string $levelName = ''): string
    {
        $clean = trim(preg_replace('/\s+/', ' ', $title));
        if ($clean === '') {
            return $this->categoryLabel($category, $levelName);
        }

        // Normalize hyphen spacing like "Al - Falaq" -> "Al-Falaq"
        $clean = preg_replace('/\s*-\s*/', '-', $clean);

        // Strip verbose parenthetical notes if title is long
        if (mb_strlen($clean) > 30) {
            $withoutParen = trim(preg_replace('/\s*\([^)]*\)/', '', $clean));
            if ($withoutParen !== '' && mb_strlen($withoutParen) <= 34) {
                $clean = $withoutParen;
            }
        }

        // If still overly long, gracefully use the category name instead of awkward truncation
        if (mb_strlen($clean) > 36) {
            return $this->categoryLabel($category, $levelName);
        }

        if ($category === QuranRubricItem::CATEGORY_SURAH) {
            if (!preg_match('/^(surah|juz)\b/i', $clean)) {
                return "Surah {$clean}";
            }

            return $clean;
        }

        if ($category === QuranRubricItem::CATEGORY_DOA) {
            return preg_match('/^do\'?a\b/i', $clean) ? $clean : "Doa {$clean}";
        }

        if ($category === QuranRubricItem::CATEGORY_HADIST) {
            return preg_match('/^hadis?ts?\b/i', $clean) ? $clean : "Hadits {$clean}";
        }

        return $clean;
    }

    /**
     * Build a crisp phrase naming either 1-2 specific items or 1-2 dominant categories
     * matching the target grades.
     *
     * @param  array<int, array{title: string, category: string, grade: string, points: int}>  $scored
     * @param  array<string, array<string, mixed>>  $byCategory
     * @param  array<int, string>  $targetGrades
     */
    private function describeFocusArea(array $scored, array $byCategory, array $targetGrades, string $levelName, string $mode): string
    {
        // Order matching items by severity (D before C for weak, A before B for strong)
        $matching = [];
        foreach ($targetGrades as $g) {
            foreach ($scored as $entry) {
                if ($entry['grade'] === $g) {
                    $matching[] = $entry;
                }
            }
        }

        if (empty($matching)) {
            return '';
        }

        // If only 1-2 specific items match and their concise labels are short, spotlight the exact item(s)!
        if (count($matching) <= 2) {
            $labels = [];
            foreach ($matching as $entry) {
                $lbl = $this->formatItemLabel($entry['title'], $entry['category'], $levelName);
                if (!in_array($lbl, $labels, true)) {
                    $labels[] = $lbl;
                }
            }
            $joined = implode(' dan ', $labels);
            if (mb_strlen($joined) <= 58) {
                return $joined;
            }
        }

        // Otherwise summarize by top 1-2 categories with highest concentration of target grades
        $catScores = [];
        foreach ($byCategory as $catKey => $catData) {
            $hitCount = 0;
            foreach ($targetGrades as $g) {
                $hitCount += $catData['counts'][$g] ?? 0;
            }
            if ($hitCount > 0) {
                $ratio = $hitCount / max(1, $catData['count']);
                $catScores[] = [
                    'label' => $catData['label'],
                    'hits' => $hitCount,
                    'ratio' => $ratio,
                    'avg' => $catData['avg'],
                ];
            }
        }

        usort($catScores, function ($a, $b) use ($mode) {
            if ($mode === 'weak') {
                if ($a['avg'] !== $b['avg']) {
                    return $a['avg'] <=> $b['avg'];
                }

                return $b['hits'] <=> $a['hits'];
            }

            if ($a['avg'] !== $b['avg']) {
                return $b['avg'] <=> $a['avg'];
            }

            return $b['hits'] <=> $a['hits'];
        });

        $topLabels = array_slice(array_column($catScores, 'label'), 0, 2);

        return implode(' dan ', $topLabels);
    }

    private function dedupeWeakLabel(string $weakText, string $strongText, string $fallback): string
    {
        if ($weakText === '') {
            return $fallback;
        }
        if ($strongText !== '' && mb_strtolower(trim($weakText)) === mb_strtolower(trim($strongText))) {
            return "beberapa poin pada {$weakText}";
        }

        return $weakText;
    }

    private function computeSeed(string $studentId, string $levelId, string $semester, string $profile, int $variant): int
    {
        $raw = "{$studentId}|{$levelId}|{$semester}|{$profile}";
        $hash = 0;
        $len = strlen($raw);
        for ($i = 0; $i < $len; $i++) {
            $hash = (($hash * 31) + ord($raw[$i])) % 2147483647;
        }

        return abs($hash + ($variant * 131));
    }

    /**
     * Pick an item deterministically from a non-empty array using seed.
     *
     * @param  array<int, string>  $options
     */
    private function pick(array $options, int $seed, int $salt = 0): string
    {
        $count = count($options);
        if ($count === 0) {
            return '';
        }

        return $options[abs($seed + ($salt * 17)) % $count];
    }

    private function composeNote(
        string $profile,
        string $stage,
        array $stageContext,
        string $asymmetry,
        string $strongText,
        string $weakBText,
        string $weakCText,
        string $weakDText,
        string $weakCDText,
        string $singleItemLabel,
        int $seed,
        array $counts,
        int $total
    ): string {
        $lvl = $stageContext['levelPhrase'];
        $nextStep = $stageContext['nextStep'];
        $homeAdvice = $stageContext['homeAdvice'];

        // Optional asymmetry clause when reading vs memorization differs clearly
        $asymmetryHint = match ($asymmetry) {
            'materi_strong_hafalan_lag' => 'Kelancaran membaca sudah sangat baik, namun hafalan perlu diperkuat lewat muroja\'ah harian.',
            'hafalan_strong_materi_lag' => 'Daya hafal Ananda sudah menonjol, namun ketelitian bacaan Materi Pokok perlu lebih dilatih.',
            default => '',
        };

        $candidates = match ($profile) {
            'SINGLE_A' => [
                "MasyaAllah, Ananda menunjukkan penguasaan yang sangat baik pada {$singleItemLabel}. Pertahankan semangat belajar dan terus lanjutkan capaian pada materi lainnya.",
                "Alhamdulillah, Ananda mampu menguasai {$singleItemLabel} dengan sangat lancar dan tartil. Semoga konsisten hingga seluruh poin pada {$lvl} tuntas sempurna.",
                "Luar biasa! Capaian Ananda pada {$singleItemLabel} sudah sangat memuaskan. Terus jaga semangat mengaji dan muroja'ah rutin di rumah.",
            ],
            'SINGLE_B' => [
                "Alhamdulillah, Ananda sudah mampu mengikuti {$singleItemLabel} dengan lancar dan baik. Tingkatkan terus ketelitian melalui latihan rutin agar semakin mantap.",
                "Perkembangan Ananda pada {$singleItemLabel} sudah baik. Dengan pengulangan rutin, InsyaAllah bacaan dan hafalan Ananda segera mencapai hasil terbaik.",
                "Ananda telah menguasai {$singleItemLabel} dengan cukup tartil. Terus semangat berlatih bersama orang tua agar semakin lancar dan konsisten.",
            ],
            'SINGLE_C' => [
                "Ananda cukup mampu mengikuti {$singleItemLabel}, namun masih memerlukan latihan lebih rutin agar bacaan semakin lancar dan mantap.",
                "Semangat belajar Ananda pada {$singleItemLabel} patut diapresiasi. Perlu pengulangan terarah melalui {$homeAdvice} agar penguasaan meningkat.",
                "Ananda sedang berproses dengan baik pada {$singleItemLabel}. Mohon dukungan pendampingan rutin di rumah agar kelancaran semakin terasah.",
            ],
            'SINGLE_D' => [
                "Ananda masih dalam tahap penyesuaian pada {$singleItemLabel}. InsyaAllah dengan bimbingan sabar dan {$homeAdvice}, kemampuan Ananda akan segera berkembang.",
                "Ananda memerlukan pendampingan lebih intensif pada {$singleItemLabel}. Terus beri motivasi positif dan latihan singkat namun rutin setiap hari di rumah.",
                "Semangat terus Ananda dalam mempelajari {$singleItemLabel}. Diperlukan pengulangan bertahap bersama guru dan orang tua agar bacaan semakin lancar.",
            ],

            'ALL_A' => [
                "MasyaAllah, capaian Ananda pada {$lvl} sangat memuaskan dengan hasil unggul di seluruh aspek. Pertahankan ketekunan dan istiqomah muroja'ah agar {$nextStep}.",
                "Alhamdulillah, Ananda menuntaskan {$lvl} dengan sangat lancar, tartil, dan konsisten. Semoga istiqomah menjaga bacaan dan {$nextStep}.",
                "Luar biasa! Penguasaan Ananda pada seluruh poin {$lvl} sangat baik dan merata. Terus jaga kualitas bacaan serta {$homeAdvice} agar prestasi ini tetap terjaga.",
                "Barakallah, prestasi Ananda pada {$lvl} sangat membanggakan dengan nilai sempurna di semua aspek. Tetap rendah hati, rajin muroja'ah, dan semangat menuju tahap selanjutnya.",
            ],

            'ALL_B' => [
                "Alhamdulillah, perkembangan Ananda pada {$lvl} berjalan lancar dan stabil di seluruh aspek. Dengan sedikit peningkatan ketelitian serta {$homeAdvice}, Ananda berpotensi meraih hasil terbaik.",
                "Capaian Ananda pada {$lvl} sudah baik dan merata di semua poin penilaian. Pertahankan semangat mengaji dan perbanyak muroja'ah agar bacaan semakin tartil dan mantap.",
                "Ananda menunjukkan konsistensi yang baik dalam mengikuti {$lvl}. Terus tingkatkan kefasihan melalui latihan rutin agar {$nextStep}.",
                "MasyaAllah, seluruh poin pada {$lvl} telah dikuasai Ananda dengan lancar. Tinggal sedikit pemantapan kelancaran dan ketelitian bacaan untuk mencapai hasil optimal.",
            ],

            'ALL_C' => [
                "Ananda menunjukkan kemauan belajar yang baik pada {$lvl}, namun kelancaran di beberapa materi masih perlu ditingkatkan. Mohon dukungan {$homeAdvice} agar hasil semakin maksimal.",
                "Perkembangan Ananda pada {$lvl} cukup baik dan terus berproses. Diperlukan pengulangan materi secara rutin di sekolah dan rumah agar bacaan serta hafalan semakin mantap.",
                "Ananda cukup mampu mengikuti {$lvl}, namun masih memerlukan pembiasaan dan latihan lebih teratur. InsyaAllah dengan {$homeAdvice}, kelancaran Ananda akan meningkat pesat.",
                "Semangat belajar Ananda pada {$lvl} perlu terus didampingi. Fokuskan pada pengulangan harian secara bertahap agar ketepatan bacaan dan hafalan semakin kuat.",
            ],

            'ALL_D' => [
                "Ananda masih dalam tahap dasar penguatan pada {$lvl} dan memerlukan pendampingan lebih intensif. Mari terus beri semangat serta {$homeAdvice} secara bertahap dan penuh kesabaran.",
                "Perkembangan Ananda pada {$lvl} membutuhkan bimbingan khusus dan pengulangan lebih rutin. Sinergi latihan singkat setiap hari di rumah akan sangat membantu kemajuan Ananda.",
                "Tetap semangat Ananda dalam belajar {$lvl}. Dengan pendampingan yang hangat, sabar, dan latihan rutin di sekolah maupun rumah, InsyaAllah kemampuan Ananda segera berkembang.",
                "Ananda masih membutuhkan bimbingan intensif dalam {$lvl}. Mohon kerja sama Ayah dan Bunda mendampingi latihan membaca harian agar Ananda makin percaya diri.",
            ],

            'AB_DOM_A' => [
                "MasyaAllah, capaian Ananda pada {$lvl} sangat unggul di hampir seluruh aspek. Tinggal sedikit pemantapan pada {$weakBText} agar seluruh materi semakin tartil dan sempurna.",
                "Alhamdulillah, Ananda tampil sangat baik dan dominan unggul pada {$lvl}. Perlu sedikit muroja'ah tambahan di {$weakBText} agar {$nextStep}.",
                "Luar biasa! Hampir seluruh poin {$lvl} dikuasai Ananda dengan sangat lancar. Dengan sedikit latihan di {$weakBText}, InsyaAllah hasilnya semakin paripurna.",
                "Barakallah, prestasi Ananda pada {$lvl} sangat membanggakan. Pertahankan keunggulan yang sudah diraih dan mantapkan lagi {$weakBText} melalui latihan rutin.",
            ],

            'AB_BALANCED' => [
                "Alhamdulillah, capaian Ananda pada {$lvl} sangat baik dengan keunggulan menonjol pada {$strongText}. Terus latih {$weakBText} secara rutin agar seluruh aspek semakin tartil.",
                "MasyaAllah, perkembangan Ananda pada {$lvl} sangat positif dan seimbang. Pertahankan hasil unggul di {$strongText} sambil memantapkan {$weakBText} lewat {$homeAdvice}.",
                "Ananda menunjukkan kemajuan yang sangat baik pada {$lvl}, khususnya di {$strongText}. Sedikit pengulangan rutin pada {$weakBText} akan membuat Ananda {$nextStep}.",
                "Capaian Ananda pada {$lvl} sudah lancar dan membanggakan. Terus jaga konsistensi pada {$strongText} serta tingkatkan ketelitian di {$weakBText} agar makin optimal.",
            ],

            'AB_DOM_B' => [
                "Alhamdulillah, Ananda sudah lancar mengikuti {$lvl} dan mulai menonjol sangat baik pada {$strongText}. Terus tingkatkan ketelitian pada {$weakBText} agar semakin banyak materi bernilai unggul.",
                "Perkembangan Ananda pada {$lvl} sudah baik dan stabil, dengan prestasi menonjol di {$strongText}. Melalui {$homeAdvice}, InsyaAllah penguasaan {$weakBText} segera menyusul optimal.",
                "Ananda mengikuti {$lvl} dengan lancar serta menunjukkan keunggulan pada {$strongText}. Pertahankan semangat mengaji dan rutin mengulang {$weakBText} agar makin tartil.",
                "Capaian Ananda pada {$lvl} sudah baik, terlebih pada {$strongText} yang sangat lancar. Sedikit latihan konsisten pada {$weakBText} akan membantu Ananda {$nextStep}.",
            ],

            'AC_DOM_A' => [
                "MasyaAllah, Ananda sangat unggul pada {$strongText} di {$lvl}. Perlu perhatian dan latihan lebih rutin pada {$weakCText} agar penguasaan seluruh materi seimbang.",
                "Alhamdulillah, potensi Ananda pada {$lvl} sangat menonjol di {$strongText}. Mari perkuat {$weakCText} melalui {$homeAdvice} supaya capaian Ananda semakin merata.",
                "Ananda sudah sangat lancar pada {$strongText}, namun masih memerlukan pendampingan tambahan pada {$weakCText}. InsyaAllah dengan pengulangan rutin hasilnya segera meningkat.",
                "Capaian Ananda pada {$strongText} patut dibanggakan. Fokuskan latihan berikutnya pada {$weakCText} agar seluruh kompetensi {$lvl} tuntas dengan baik.",
            ],

            'AC_DOM_C' => [
                "Ananda memiliki potensi yang sangat baik sebagaimana terlihat pada {$strongText}. Perlu latihan lebih rutin dan terarah pada {$weakCText} agar seluruh poin pada {$lvl} semakin lancar.",
                "Alhamdulillah, Ananda sudah unggul di {$strongText}. Dengan dukungan {$homeAdvice}, InsyaAllah penguasaan pada {$weakCText} juga akan segera menyusul baik.",
                "Keunggulan Ananda pada {$strongText} menjadi modal semangat yang bagus di {$lvl}. Tingkatkan terus pengulangan pada {$weakCText} agar kelancaran semakin meningkat.",
                "Ananda sudah mampu tampil sangat baik di {$strongText}, namun sebagian materi seperti {$weakCText} masih perlu bimbingan rutin agar hasilnya lebih merata.",
            ],

            'AD_POLARIZED' => [
                "Ananda memiliki potensi sangat baik pada {$strongText}, namun masih memerlukan pendampingan intensif pada {$weakDText}. Mohon sinergi {$homeAdvice} agar ketertinggalan segera teratasi.",
                "Alhamdulillah, kemampuan Ananda menonjol pada {$strongText}. Fokus utama pembinaan saat ini adalah bimbingan khusus dan pengulangan bertahap pada {$weakDText} agar hasil {$lvl} seimbang.",
                "Potensi Ananda terlihat jelas melalui capaian unggul di {$strongText}. Diperlukan perhatian dan latihan rutin bersama orang tua khususnya pada {$weakDText} agar Ananda tidak tertinggal.",
            ],

            'BC_DOM_B' => [
                "Alhamdulillah, sebagian besar poin pada {$lvl} sudah diikuti Ananda dengan lancar, terutama pada {$strongText}. Perlu pengulangan lebih rutin pada {$weakCText} agar semakin mantap.",
                "Perkembangan Ananda pada {$lvl} cukup baik dan mayoritas sudah lancar. Tingkatkan latihan pada {$weakCText} melalui {$homeAdvice} supaya seluruh materi semakin solid.",
                "Ananda sudah baik pada {$strongText}, namun masih memerlukan latihan tambahan di {$weakCText}. InsyaAllah dengan ketekunan mengulang di rumah, kelancaran akan segera meningkat.",
                "Capaian Ananda pada {$lvl} berjalan cukup lancar. Pertahankan hasil baik di {$strongText} dan luangkan waktu khusus mengulang {$weakCText} secara konsisten.",
            ],

            'BC_DOM_C' => [
                "Ananda sudah menunjukkan kemampuan baik pada {$strongText}, namun sebagian besar materi seperti {$weakCText} masih perlu latihan rutin agar semakin lancar.",
                "Perkembangan Ananda pada {$lvl} terus berjalan dengan modal baik di {$strongText}. Mohon pendampingan {$homeAdvice} khususnya untuk memperkuat {$weakCText}.",
                "Semangat belajar Ananda sudah terlihat pada {$strongText}. Diperlukan bimbingan dan pengulangan lebih intensif pada {$weakCText} agar target {$lvl} tercapai optimal.",
                "Ananda cukup mampu mengikuti {$lvl} dan sudah lancar di {$strongText}. Perbanyak latihan terarah pada {$weakCText} di rumah agar kelancaran semakin meningkat.",
            ],

            'BD_MIX' => [
                "Ananda sudah cukup lancar pada {$strongText}, namun masih memerlukan bimbingan intensif pada {$weakDText}. Mohon dukungan {$homeAdvice} agar materi yang tertinggal segera dikuasai.",
                "Alhamdulillah, Ananda menunjukkan kemajuan baik pada {$strongText}. Fokus pendampingan selanjutnya adalah pengulangan bertahap dan intensif pada {$weakDText}.",
                "Capaian Ananda pada {$strongText} sudah baik, tetapi {$weakDText} masih butuh perhatian khusus. Sinergi latihan rutin di sekolah dan rumah sangat membantu kemajuan Ananda.",
            ],

            'CD_DOM_C' => [
                "Ananda terus berproses dalam {$lvl}, namun masih memerlukan bimbingan terarah terutama pada {$weakDText}. Mohon dukungan {$homeAdvice} agar kelancaran semakin meningkat.",
                "Semangat belajar Ananda perlu terus didampingi secara sabar. Perbanyak latihan harian khususnya pada {$weakDText} serta penguatan {$weakCText} agar kemampuan berkembang bertahap.",
                "Ananda cukup berusaha mengikuti {$lvl}, tetapi masih membutuhkan pendampingan intensif pada {$weakDText}. Latihan singkat namun konsisten setiap hari di rumah akan sangat membantu.",
            ],

            'CD_DOM_D' => [
                "Ananda masih membutuhkan pendampingan intensif dan pengulangan bertahap pada {$lvl}, khususnya pada {$weakDText}. Mari terus beri motivasi positif disertai {$homeAdvice}.",
                "Perkembangan Ananda pada {$lvl} memerlukan perhatian khusus bersama guru dan orang tua, terutama pada {$weakDText}. Dengan kesabaran dan latihan rutin harian, InsyaAllah Ananda segera berkembang.",
                "Tetap semangat Ananda dalam berlatih {$lvl}. Fokuskan pendampingan harian di rumah pada {$weakDText} secara perlahan agar rasa percaya diri dan kelancaran Ananda tumbuh baik.",
            ],

            'ABC_HIGH' => [
                "Alhamdulillah, capaian Ananda pada {$lvl} secara keseluruhan sangat baik, terutama pada {$strongText}. Perlu sedikit latihan tambahan di {$weakCText} agar semua aspek merata unggul.",
                "MasyaAllah, perkembangan Ananda pada {$lvl} sangat menggembirakan dengan keunggulan di {$strongText}. Fokuskan pengulangan pada {$weakCText} melalui {$homeAdvice} agar {$nextStep}.",
                "Ananda menunjukkan penguasaan yang baik hingga sangat baik di sebagian besar {$lvl}. Dengan muroja'ah rutin pada {$weakCText}, InsyaAllah seluruh capaian akan makin mantap.",
                "Prestasi Ananda pada {$strongText} sangat baik dan membanggakan. Tingkatkan kembali kelancaran pada {$weakCText} agar tidak ada materi yang tertinggal.",
            ],

            'ABC_MID' => [
                "Perkembangan Ananda pada {$lvl} cukup baik dan dinamis, dengan keunggulan pada {$strongText}. Perlu konsistensi latihan pada {$weakCText} agar seluruh materi semakin lancar.",
                "Alhamdulillah, Ananda sudah unggul di {$strongText} dan lancar di beberapa poin lain. Mohon dukungan {$homeAdvice} untuk mengejar kelancaran pada {$weakCText}.",
                "Ananda memiliki potensi baik di {$lvl} sebagaimana tampak pada {$strongText}. Pertahankan semangat belajar sambil rutin mengulang {$weakCText} agar hasilnya makin merata.",
                "Capaian Ananda pada {$lvl} terus berkembang. Apresiasi atas hasil baik di {$strongText}, dan mari perkuat {$weakCText} melalui pengulangan teratur setiap hari.",
            ],

            'ABD_MIX' => [
                "Ananda menunjukkan potensi sangat baik pada {$strongText}, namun terdapat materi yang memerlukan bimbingan intensif yaitu {$weakDText}. Mohon dukungan {$homeAdvice} agar segera seimbang.",
                "Alhamdulillah, sebagian besar capaian {$lvl} Ananda sudah baik hingga sangat baik. Fokus pendampingan saat ini adalah memperkuat {$weakDText} secara bertahap agar tidak tertinggal.",
                "Kemampuan Ananda pada {$strongText} sangat membanggakan. Perlu perhatian khusus dan pengulangan rutin di rumah pada {$weakDText} agar seluruh poin pada {$lvl} tuntas optimal.",
            ],

            'ACD_MIX' => [
                "Ananda memiliki keunggulan jelas pada {$strongText} sebagai modal semangat belajar. Namun masih diperlukan bimbingan terarah dan latihan rutin pada {$weakCDText}.",
                "Alhamdulillah, Ananda mampu unggul pada {$strongText}. Mohon kerja sama pendampingan {$homeAdvice} untuk mengejar penguasaan pada {$weakCDText} secara bertahap.",
                "Potensi Ananda terlihat baik pada {$strongText}, sementara {$weakCDText} masih perlu pengulangan intensif. InsyaAllah dengan latihan sabar dan konsisten, hasilnya segera meningkat.",
            ],

            'BCD_MID' => [
                "Ananda sudah menunjukkan kemampuan baik pada {$strongText}, namun masih memerlukan latihan rutin di {$weakCText} serta bimbingan intensif pada {$weakDText}.",
                "Perkembangan Ananda pada {$lvl} sudah tampak baik di {$strongText}. Perlu pendampingan lebih konsisten melalui {$homeAdvice}, khususnya untuk menguatkan {$weakDText}.",
                "Capaian Ananda pada {$strongText} cukup membesarkan hati. Mari dampingi lebih intensif pada {$weakDText} dan rutin mengulang {$weakCText} agar kemampuan meningkat merata.",
            ],

            'BCD_LOW' => [
                "Ananda masih memerlukan pendampingan rutin dan bertahap pada {$lvl}, terutama pada {$weakDText}. Pertahankan modal baik di {$strongText} serta perbanyak {$homeAdvice}.",
                "Semangat belajar Ananda pada {$lvl} perlu terus dikuatkan. Mohon dukungan latihan harian di rumah, khususnya bimbingan intensif pada {$weakCDText} agar kelancaran segera meningkat.",
                "Ananda sudah mulai menguasai {$strongText}, namun sebagian besar materi seperti {$weakCDText} masih membutuhkan pengulangan intensif bersama guru dan orang tua.",
            ],

            'ABCD_HIGH' => [
                "Capaian Ananda pada {$lvl} cukup variatif dengan keunggulan menonjol pada {$strongText}. Perlu pendampingan khusus pada {$weakDText} agar seluruh materi berkembang seimbang.",
                "Alhamdulillah, Ananda memiliki potensi sangat baik di {$strongText}. Fokus evaluasi saat ini adalah mendampingi {$weakDText} melalui {$homeAdvice} supaya tidak tertinggal.",
                "Ananda sudah tampil unggul pada {$strongText}, namun masih terdapat ketimpangan pada {$weakDText}. Dengan latihan terarah di rumah, InsyaAllah capaian {$lvl} segera merata baik.",
            ],

            'ABCD_LOW' => [
                "Ananda memiliki modal baik pada {$strongText}, namun masih membutuhkan pendampingan menyeluruh pada {$weakCDText}. Mohon sinergi {$homeAdvice} secara rutin dan sabar.",
                "Potensi Ananda sudah terlihat pada {$strongText}, tetapi sebagian materi seperti {$weakCDText} perlu pengulangan intensif. Terus beri semangat agar kemajuan Ananda semakin konsisten.",
                "Ananda sedang berproses dengan beragam capaian di {$lvl}. Pertahankan hal baik di {$strongText} dan fokuskan bimbingan harian pada {$weakCDText} agar kelancaran segera meningkat.",
            ],

            default => [
                "Alhamdulillah, perkembangan Ananda pada {$lvl} terus berjalan. Terus jaga semangat mengaji dan {$homeAdvice} agar capaian semakin optimal.",
            ],
        };

        $note = $this->pick($candidates, $seed);

        // Append reading-vs-memorization asymmetry insight when it fits cleanly within MAX_AUTO_LENGTH
        if ($asymmetryHint !== '' && !in_array($profile, ['ALL_A', 'ALL_B', 'ALL_C', 'ALL_D', 'SINGLE_A', 'SINGLE_B', 'SINGLE_C', 'SINGLE_D'], true)) {
            $withAsymmetry = "{$note} {$asymmetryHint}";
            if (mb_strlen($withAsymmetry) <= self::MAX_AUTO_LENGTH) {
                $note = $withAsymmetry;
            }
        }

        return $this->enforceCleanLength($note, self::MAX_AUTO_LENGTH);
    }

    /**
     * Guarantee clean sentence-boundary output strictly within max length.
     */
    private function enforceCleanLength(string $text, int $maxLength): string
    {
        $clean = trim(preg_replace('/\s+/', ' ', $text));
        if (mb_strlen($clean) <= $maxLength) {
            return $clean;
        }

        // Try dropping the last sentence cleanly first
        $sentences = preg_split('/(?<=[.!])\s+/', $clean) ?: [$clean];
        while (count($sentences) > 1 && mb_strlen(implode(' ', $sentences)) > $maxLength) {
            array_pop($sentences);
        }
        $joined = trim(implode(' ', $sentences));
        if (mb_strlen($joined) <= $maxLength) {
            return $joined;
        }

        // Final hard word-boundary safeguard
        $cut = mb_substr($joined, 0, $maxLength - 1);
        $lastSpace = mb_strrpos($cut, ' ');
        if ($lastSpace !== false && $lastSpace > 40) {
            $cut = mb_substr($cut, 0, $lastSpace);
        }

        return rtrim($cut, ' ,;:-') . '.';
    }
}
