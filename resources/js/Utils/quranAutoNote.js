/**
 * Multi-layer deterministic pedagogical auto-note generator for Program Al-Qur'an Metode Ummi.
 *
 * Synchronized 1:1 with App\Modules\Quran\Services\QuranAutoNoteService.php.
 *
 * Analyzes:
 *  1. Exact grade presence signature (all 15 non-empty subsets of A/B/C/D -> 26 profiles)
 *  2. Grade dominance ratios & weighted Ummi GPA index (A=4, B=3, C=2, D=1)
 *  3. Per-category mastery & Reading (Materi Pokok) vs Memorization (Hafalan) asymmetry
 *  4. Bottleneck item spotlighting (specific 1-2 lagging items or top 1-2 categories)
 *  5. Ummi stage context (Jilid 1-3, Jilid 4-6, Al-Qur'an/Tajwid/Ghorib, Munaqosyah, Tahfidz)
 *  6. Deterministic anti-monotony variation seeded per student + level + semester + variant index
 */

export const MAX_AUTO_LENGTH = 300;
export const MAX_TEACHER_NOTE_LENGTH = 500;

const GRADE_POINTS = {
    A: 4,
    B: 3,
    C: 2,
    D: 1,
};

const CATEGORY_LABELS = {
    materi: 'Materi Pokok',
    surah_pendek: 'Surah Pendek',
    hadist: 'Hafalan Hadits',
    doa_harian: 'Doa Harian',
    niat_sholat: 'Niat Sholat & Bersuci',
    bacaan_sholat: 'Bacaan Sholat',
};

const HAFALAN_CATEGORIES = [
    'surah_pendek',
    'hadist',
    'doa_harian',
    'niat_sholat',
    'bacaan_sholat',
];

function detectStage(levelName = '') {
    const low = String(levelName || '').trim().toLowerCase();
    if (!low || low === '-') return 'umum';
    if (low.includes('tahfidz') || low.includes('tahfizh')) return 'tahfidz';
    if (low.includes('munaqos')) return 'munaqosyah';
    if (low.includes('tajwid') || low.includes('ghorib') || low.includes('qur')) return 'alquran';
    if (/jilid\s*[456]/.test(low)) return 'menengah';
    if (/jilid\s*[123]/.test(low)) return 'dasar';
    return 'umum';
}

function stageDescriptors(stage, levelName = '') {
    const cleanLevel = levelName && levelName !== '-' ? levelName : "Al-Qur'an";
    switch (stage) {
        case 'dasar':
            return {
                levelPhrase: `pembelajaran ${cleanLevel}`,
                nextStep: 'siap melangkah ke jilid berikutnya',
                homeAdvice: 'latihan membaca rutin di rumah bersama orang tua',
            };
        case 'menengah':
            return {
                levelPhrase: `pembelajaran ${cleanLevel}`,
                nextStep: "semakin siap menuju tahap Al-Qur'an",
                homeAdvice: 'latihan ketelitian bacaan dan tajwid secara rutin di rumah',
            };
        case 'alquran':
            return {
                levelPhrase: `tahap ${cleanLevel}`,
                nextStep: 'semakin mantap dalam tartil dan fashohah',
                homeAdvice: "pembiasaan tilawah tartil dan muroja'ah harian di rumah",
            };
        case 'munaqosyah':
            return {
                levelPhrase: `persiapan ${cleanLevel}`,
                nextStep: 'semakin siap menghadapi evaluasi munaqosyah',
                homeAdvice: "muroja'ah intensif dan latihan tartil setiap hari",
            };
        case 'tahfidz':
            return {
                levelPhrase: `program ${cleanLevel}`,
                nextStep: 'semakin mutqin dalam menjaga dan menambah hafalan',
                homeAdvice: "muroja'ah hafalan secara istiqomah bersama orang tua di rumah",
            };
        default:
            return {
                levelPhrase: `pembelajaran ${cleanLevel}`,
                nextStep: 'terus meningkat di tahap berikutnya',
                homeAdvice: "latihan membaca dan muroja'ah rutin di rumah",
            };
    }
}

function categoryLabel(category, levelName = '') {
    if (category === 'surah_pendek' && String(levelName || '').toLowerCase().includes('tahfidz')) {
        return "Hafalan Al-Qur'an";
    }
    return CATEGORY_LABELS[category] || "Materi Al-Qur'an";
}

function formatItemLabel(title, category, levelName = '') {
    let clean = String(title || '').replace(/\s+/g, ' ').trim();
    if (!clean) return categoryLabel(category, levelName);

    clean = clean.replace(/\s*-\s*/g, '-');

    if (clean.length > 30) {
        const withoutParen = clean.replace(/\s*\([^)]*\)/g, '').trim();
        if (withoutParen && withoutParen.length <= 34) {
            clean = withoutParen;
        }
    }

    if (clean.length > 36) {
        return categoryLabel(category, levelName);
    }

    if (category === 'surah_pendek') {
        return /^(surah|juz)\b/i.test(clean) ? clean : `Surah ${clean}`;
    }
    if (category === 'doa_harian') {
        return /^do'?a\b/i.test(clean) ? clean : `Doa ${clean}`;
    }
    if (category === 'hadist') {
        return /^hadis?ts?\b/i.test(clean) ? clean : `Hadits ${clean}`;
    }

    return clean;
}

function resolveProfile(counts, total, avg, pctA, pctB, pctC) {
    const mask =
        (counts.A > 0 ? 'A' : '') +
        (counts.B > 0 ? 'B' : '') +
        (counts.C > 0 ? 'C' : '') +
        (counts.D > 0 ? 'D' : '');

    if (total === 1) {
        switch (mask) {
            case 'A':
                return ['SINGLE_A', 'Sangat Lancar (A)'];
            case 'B':
                return ['SINGLE_B', 'Lancar (B)'];
            case 'C':
                return ['SINGLE_C', 'Perlu Latihan (C)'];
            default:
                return ['SINGLE_D', 'Perlu Pendampingan (D)'];
        }
    }

    switch (mask) {
        case 'A':
            return ['ALL_A', 'Semua A · Mumtaz'];
        case 'B':
            return ['ALL_B', 'Semua B · Lancar Stabil'];
        case 'C':
            return ['ALL_C', 'Semua C · Perlu Penguatan'];
        case 'D':
            return ['ALL_D', 'Semua D · Pendampingan Intensif'];
        case 'AB':
            if (pctA >= 0.65) return ['AB_DOM_A', 'Dominan A + B'];
            if (pctA >= 0.35) return ['AB_BALANCED', 'Seimbang A & B'];
            return ['AB_DOM_B', 'Dominan B + A'];
        case 'AC':
            return pctA >= 0.5 ? ['AC_DOM_A', 'Dominan A + C'] : ['AC_DOM_C', 'Kombinasi A & C'];
        case 'AD':
            return ['AD_POLARIZED', 'Kontras A & D'];
        case 'BC':
            return pctB >= 0.55 ? ['BC_DOM_B', 'Dominan B + C'] : ['BC_DOM_C', 'Dominan C + B'];
        case 'BD':
            return ['BD_MIX', 'Kombinasi B & D'];
        case 'CD':
            return pctC >= 0.5 ? ['CD_DOM_C', 'Dominan C + D'] : ['CD_DOM_D', 'Dominan D + C'];
        case 'ABC':
            return avg >= 3.25
                ? ['ABC_HIGH', 'Kombinasi A, B, C · Baik']
                : ['ABC_MID', 'Kombinasi A, B, C · Berkembang'];
        case 'ABD':
            return ['ABD_MIX', 'Kombinasi A, B, D'];
        case 'ACD':
            return ['ACD_MIX', 'Kombinasi A, C, D'];
        case 'BCD':
            return avg >= 2.25
                ? ['BCD_MID', 'Kombinasi B, C, D · Cukup']
                : ['BCD_LOW', 'Kombinasi B, C, D · Pendampingan'];
        case 'ABCD':
            return avg >= 2.75
                ? ['ABCD_HIGH', 'Lengkap A-D · Berpotensi']
                : ['ABCD_LOW', 'Lengkap A-D · Bimbingan Menyeluruh'];
        default:
            return ['ALL_B', 'Lancar'];
    }
}

function describeFocusArea(scored, byCategory, targetGrades, levelName, mode) {
    const matching = [];
    for (const g of targetGrades) {
        for (const entry of scored) {
            if (entry.grade === g) matching.push(entry);
        }
    }

    if (matching.length === 0) return '';

    if (matching.length <= 2) {
        const labels = [];
        for (const entry of matching) {
            const lbl = formatItemLabel(entry.title, entry.category, levelName);
            if (!labels.includes(lbl)) labels.push(lbl);
        }
        const joined = labels.join(' dan ');
        if (joined.length <= 58) return joined;
    }

    const catScores = [];
    for (const catData of Object.values(byCategory)) {
        let hits = 0;
        for (const g of targetGrades) {
            hits += catData.counts[g] || 0;
        }
        if (hits > 0) {
            catScores.push({
                label: catData.label,
                hits,
                avg: catData.avg,
            });
        }
    }

    catScores.sort((a, b) => {
        if (mode === 'weak') {
            if (a.avg !== b.avg) return a.avg - b.avg;
            return b.hits - a.hits;
        }
        if (a.avg !== b.avg) return b.avg - a.avg;
        return b.hits - a.hits;
    });

    return catScores
        .slice(0, 2)
        .map((c) => c.label)
        .join(' dan ');
}

function dedupeWeakLabel(weakText, strongText, fallback) {
    if (!weakText) return fallback;
    if (strongText && weakText.trim().toLowerCase() === strongText.trim().toLowerCase()) {
        return `beberapa poin pada ${weakText}`;
    }
    return weakText;
}

function computeSeed(studentId, levelId, semester, profile, variant = 0) {
    const raw = `${studentId}|${levelId}|${semester}|${profile}`;
    let hash = 0;
    for (let i = 0; i < raw.length; i++) {
        hash = (hash * 31 + raw.charCodeAt(i)) % 2147483647;
    }
    return Math.abs(hash + Number(variant || 0) * 131);
}

function pick(options, seed, salt = 0) {
    if (!options || options.length === 0) return '';
    return options[Math.abs(seed + salt * 17) % options.length];
}

function enforceCleanLength(text, maxLength = MAX_AUTO_LENGTH) {
    const clean = String(text || '').replace(/\s+/g, ' ').trim();
    if (clean.length <= maxLength) return clean;

    const sentences = clean.split(/(?<=[.!])\s+/);
    while (sentences.length > 1 && sentences.join(' ').length > maxLength) {
        sentences.pop();
    }
    const joined = sentences.join(' ').trim();
    if (joined.length <= maxLength) return joined;

    let cut = joined.slice(0, maxLength - 1);
    const lastSpace = cut.lastIndexOf(' ');
    if (lastSpace > 40) {
        cut = cut.slice(0, lastSpace);
    }
    return `${cut.replace(/[ ,;:-]+$/, '')}.`;
}

function composeNote({
    profile,
    stageContext,
    asymmetry,
    strongText,
    weakBText,
    weakCText,
    weakDText,
    weakCDText,
    singleItemLabel,
    seed,
}) {
    const { levelPhrase: lvl, nextStep, homeAdvice } = stageContext;

    const asymmetryHint =
        asymmetry === 'materi_strong_hafalan_lag'
            ? "Kelancaran membaca sudah sangat baik, namun hafalan perlu diperkuat lewat muroja'ah harian."
            : asymmetry === 'hafalan_strong_materi_lag'
              ? 'Daya hafal Ananda sudah menonjol, namun ketelitian bacaan Materi Pokok perlu lebih dilatih.'
              : '';

    const templates = {
        SINGLE_A: [
            `MasyaAllah, Ananda menunjukkan penguasaan yang sangat baik pada ${singleItemLabel}. Pertahankan semangat belajar dan terus lanjutkan capaian pada materi lainnya.`,
            `Alhamdulillah, Ananda mampu menguasai ${singleItemLabel} dengan sangat lancar dan tartil. Semoga konsisten hingga seluruh poin pada ${lvl} tuntas sempurna.`,
            `Luar biasa! Capaian Ananda pada ${singleItemLabel} sudah sangat memuaskan. Terus jaga semangat mengaji dan muroja'ah rutin di rumah.`,
        ],
        SINGLE_B: [
            `Alhamdulillah, Ananda sudah mampu mengikuti ${singleItemLabel} dengan lancar dan baik. Tingkatkan terus ketelitian melalui latihan rutin agar semakin mantap.`,
            `Perkembangan Ananda pada ${singleItemLabel} sudah baik. Dengan pengulangan rutin, InsyaAllah bacaan dan hafalan Ananda segera mencapai hasil terbaik.`,
            `Ananda telah menguasai ${singleItemLabel} dengan cukup tartil. Terus semangat berlatih bersama orang tua agar semakin lancar dan konsisten.`,
        ],
        SINGLE_C: [
            `Ananda cukup mampu mengikuti ${singleItemLabel}, namun masih memerlukan latihan lebih rutin agar bacaan semakin lancar dan mantap.`,
            `Semangat belajar Ananda pada ${singleItemLabel} patut diapresiasi. Perlu pengulangan terarah melalui ${homeAdvice} agar penguasaan meningkat.`,
            `Ananda sedang berproses dengan baik pada ${singleItemLabel}. Mohon dukungan pendampingan rutin di rumah agar kelancaran semakin terasah.`,
        ],
        SINGLE_D: [
            `Ananda masih dalam tahap penyesuaian pada ${singleItemLabel}. InsyaAllah dengan bimbingan sabar dan ${homeAdvice}, kemampuan Ananda akan segera berkembang.`,
            `Ananda memerlukan pendampingan lebih intensif pada ${singleItemLabel}. Terus beri motivasi positif dan latihan singkat namun rutin setiap hari di rumah.`,
            `Semangat terus Ananda dalam mempelajari ${singleItemLabel}. Diperlukan pengulangan bertahap bersama guru dan orang tua agar bacaan semakin lancar.`,
        ],
        ALL_A: [
            `MasyaAllah, capaian Ananda pada ${lvl} sangat memuaskan dengan hasil unggul di seluruh aspek. Pertahankan ketekunan dan istiqomah muroja'ah agar ${nextStep}.`,
            `Alhamdulillah, Ananda menuntaskan ${lvl} dengan sangat lancar, tartil, dan konsisten. Semoga istiqomah menjaga bacaan dan ${nextStep}.`,
            `Luar biasa! Penguasaan Ananda pada seluruh poin ${lvl} sangat baik dan merata. Terus jaga kualitas bacaan serta ${homeAdvice} agar prestasi ini tetap terjaga.`,
            `Barakallah, prestasi Ananda pada ${lvl} sangat membanggakan dengan nilai sempurna di semua aspek. Tetap rendah hati, rajin muroja'ah, dan semangat menuju tahap selanjutnya.`,
        ],
        ALL_B: [
            `Alhamdulillah, perkembangan Ananda pada ${lvl} berjalan lancar dan stabil di seluruh aspek. Dengan sedikit peningkatan ketelitian serta ${homeAdvice}, Ananda berpotensi meraih hasil terbaik.`,
            `Capaian Ananda pada ${lvl} sudah baik dan merata di semua poin penilaian. Pertahankan semangat mengaji dan perbanyak muroja'ah agar bacaan semakin tartil dan mantap.`,
            `Ananda menunjukkan konsistensi yang baik dalam mengikuti ${lvl}. Terus tingkatkan kefasihan melalui latihan rutin agar ${nextStep}.`,
            `MasyaAllah, seluruh poin pada ${lvl} telah dikuasai Ananda dengan lancar. Tinggal sedikit pemantapan kelancaran dan ketelitian bacaan untuk mencapai hasil optimal.`,
        ],
        ALL_C: [
            `Ananda menunjukkan kemauan belajar yang baik pada ${lvl}, namun kelancaran di beberapa materi masih perlu ditingkatkan. Mohon dukungan ${homeAdvice} agar hasil semakin maksimal.`,
            `Perkembangan Ananda pada ${lvl} cukup baik dan terus berproses. Diperlukan pengulangan materi secara rutin di sekolah dan rumah agar bacaan serta hafalan semakin mantap.`,
            `Ananda cukup mampu mengikuti ${lvl}, namun masih memerlukan pembiasaan dan latihan lebih teratur. InsyaAllah dengan ${homeAdvice}, kelancaran Ananda akan meningkat pesat.`,
            `Semangat belajar Ananda pada ${lvl} perlu terus didampingi. Fokuskan pada pengulangan harian secara bertahap agar ketepatan bacaan dan hafalan semakin kuat.`,
        ],
        ALL_D: [
            `Ananda masih dalam tahap dasar penguatan pada ${lvl} dan memerlukan pendampingan lebih intensif. Mari terus beri semangat serta ${homeAdvice} secara bertahap dan penuh kesabaran.`,
            `Perkembangan Ananda pada ${lvl} membutuhkan bimbingan khusus dan pengulangan lebih rutin. Sinergi latihan singkat setiap hari di rumah akan sangat membantu kemajuan Ananda.`,
            `Tetap semangat Ananda dalam belajar ${lvl}. Dengan pendampingan yang hangat, sabar, dan latihan rutin di sekolah maupun rumah, InsyaAllah kemampuan Ananda segera berkembang.`,
            `Ananda masih membutuhkan bimbingan intensif dalam ${lvl}. Mohon kerja sama Ayah dan Bunda mendampingi latihan membaca harian agar Ananda makin percaya diri.`,
        ],
        AB_DOM_A: [
            `MasyaAllah, capaian Ananda pada ${lvl} sangat unggul di hampir seluruh aspek. Tinggal sedikit pemantapan pada ${weakBText} agar seluruh materi semakin tartil dan sempurna.`,
            `Alhamdulillah, Ananda tampil sangat baik dan dominan unggul pada ${lvl}. Perlu sedikit muroja'ah tambahan di ${weakBText} agar ${nextStep}.`,
            `Luar biasa! Hampir seluruh poin ${lvl} dikuasai Ananda dengan sangat lancar. Dengan sedikit latihan di ${weakBText}, InsyaAllah hasilnya semakin paripurna.`,
            `Barakallah, prestasi Ananda pada ${lvl} sangat membanggakan. Pertahankan keunggulan yang sudah diraih dan mantapkan lagi ${weakBText} melalui latihan rutin.`,
        ],
        AB_BALANCED: [
            `Alhamdulillah, capaian Ananda pada ${lvl} sangat baik dengan keunggulan menonjol pada ${strongText}. Terus latih ${weakBText} secara rutin agar seluruh aspek semakin tartil.`,
            `MasyaAllah, perkembangan Ananda pada ${lvl} sangat positif dan seimbang. Pertahankan hasil unggul di ${strongText} sambil memantapkan ${weakBText} lewat ${homeAdvice}.`,
            `Ananda menunjukkan kemajuan yang sangat baik pada ${lvl}, khususnya di ${strongText}. Sedikit pengulangan rutin pada ${weakBText} akan membuat Ananda ${nextStep}.`,
            `Capaian Ananda pada ${lvl} sudah lancar dan membanggakan. Terus jaga konsistensi pada ${strongText} serta tingkatkan ketelitian di ${weakBText} agar makin optimal.`,
        ],
        AB_DOM_B: [
            `Alhamdulillah, Ananda sudah lancar mengikuti ${lvl} dan mulai menonjol sangat baik pada ${strongText}. Terus tingkatkan ketelitian pada ${weakBText} agar semakin banyak materi bernilai unggul.`,
            `Perkembangan Ananda pada ${lvl} sudah baik dan stabil, dengan prestasi menonjol di ${strongText}. Melalui ${homeAdvice}, InsyaAllah penguasaan ${weakBText} segera menyusul optimal.`,
            `Ananda mengikuti ${lvl} dengan lancar serta menunjukkan keunggulan pada ${strongText}. Pertahankan semangat mengaji dan rutin mengulang ${weakBText} agar makin tartil.`,
            `Capaian Ananda pada ${lvl} sudah baik, terlebih pada ${strongText} yang sangat lancar. Sedikit latihan konsisten pada ${weakBText} akan membantu Ananda ${nextStep}.`,
        ],
        AC_DOM_A: [
            `MasyaAllah, Ananda sangat unggul pada ${strongText} di ${lvl}. Perlu perhatian dan latihan lebih rutin pada ${weakCText} agar penguasaan seluruh materi seimbang.`,
            `Alhamdulillah, potensi Ananda pada ${lvl} sangat menonjol di ${strongText}. Mari perkuat ${weakCText} melalui ${homeAdvice} supaya capaian Ananda semakin merata.`,
            `Ananda sudah sangat lancar pada ${strongText}, namun masih memerlukan pendampingan tambahan pada ${weakCText}. InsyaAllah dengan pengulangan rutin hasilnya segera meningkat.`,
            `Capaian Ananda pada ${strongText} patut dibanggakan. Fokuskan latihan berikutnya pada ${weakCText} agar seluruh kompetensi ${lvl} tuntas dengan baik.`,
        ],
        AC_DOM_C: [
            `Ananda memiliki potensi yang sangat baik sebagaimana terlihat pada ${strongText}. Perlu latihan lebih rutin dan terarah pada ${weakCText} agar seluruh poin pada ${lvl} semakin lancar.`,
            `Alhamdulillah, Ananda sudah unggul di ${strongText}. Dengan dukungan ${homeAdvice}, InsyaAllah penguasaan pada ${weakCText} juga akan segera menyusul baik.`,
            `Keunggulan Ananda pada ${strongText} menjadi modal semangat yang bagus di ${lvl}. Tingkatkan terus pengulangan pada ${weakCText} agar kelancaran semakin meningkat.`,
            `Ananda sudah mampu tampil sangat baik di ${strongText}, namun sebagian materi seperti ${weakCText} masih perlu bimbingan rutin agar hasilnya lebih merata.`,
        ],
        AD_POLARIZED: [
            `Ananda memiliki potensi sangat baik pada ${strongText}, namun masih memerlukan pendampingan intensif pada ${weakDText}. Mohon sinergi ${homeAdvice} agar ketertinggalan segera teratasi.`,
            `Alhamdulillah, kemampuan Ananda menonjol pada ${strongText}. Fokus utama pembinaan saat ini adalah bimbingan khusus dan pengulangan bertahap pada ${weakDText} agar hasil ${lvl} seimbang.`,
            `Potensi Ananda terlihat jelas melalui capaian unggul di ${strongText}. Diperlukan perhatian dan latihan rutin bersama orang tua khususnya pada ${weakDText} agar Ananda tidak tertinggal.`,
        ],
        BC_DOM_B: [
            `Alhamdulillah, sebagian besar poin pada ${lvl} sudah diikuti Ananda dengan lancar, terutama pada ${strongText}. Perlu pengulangan lebih rutin pada ${weakCText} agar semakin mantap.`,
            `Perkembangan Ananda pada ${lvl} cukup baik dan mayoritas sudah lancar. Tingkatkan latihan pada ${weakCText} melalui ${homeAdvice} supaya seluruh materi semakin solid.`,
            `Ananda sudah baik pada ${strongText}, namun masih memerlukan latihan tambahan di ${weakCText}. InsyaAllah dengan ketekunan mengulang di rumah, kelancaran akan segera meningkat.`,
            `Capaian Ananda pada ${lvl} berjalan cukup lancar. Pertahankan hasil baik di ${strongText} dan luangkan waktu khusus mengulang ${weakCText} secara konsisten.`,
        ],
        BC_DOM_C: [
            `Ananda sudah menunjukkan kemampuan baik pada ${strongText}, namun sebagian besar materi seperti ${weakCText} masih perlu latihan rutin agar semakin lancar.`,
            `Perkembangan Ananda pada ${lvl} terus berjalan dengan modal baik di ${strongText}. Mohon pendampingan ${homeAdvice} khususnya untuk memperkuat ${weakCText}.`,
            `Semangat belajar Ananda sudah terlihat pada ${strongText}. Diperlukan bimbingan dan pengulangan lebih intensif pada ${weakCText} agar target ${lvl} tercapai optimal.`,
            `Ananda cukup mampu mengikuti ${lvl} dan sudah lancar di ${strongText}. Perbanyak latihan terarah pada ${weakCText} di rumah agar kelancaran semakin meningkat.`,
        ],
        BD_MIX: [
            `Ananda sudah cukup lancar pada ${strongText}, namun masih memerlukan bimbingan intensif pada ${weakDText}. Mohon dukungan ${homeAdvice} agar materi yang tertinggal segera dikuasai.`,
            `Alhamdulillah, Ananda menunjukkan kemajuan baik pada ${strongText}. Fokus pendampingan selanjutnya adalah pengulangan bertahap dan intensif pada ${weakDText}.`,
            `Capaian Ananda pada ${strongText} sudah baik, tetapi ${weakDText} masih butuh perhatian khusus. Sinergi latihan rutin di sekolah dan rumah sangat membantu kemajuan Ananda.`,
        ],
        CD_DOM_C: [
            `Ananda terus berproses dalam ${lvl}, namun masih memerlukan bimbingan terarah terutama pada ${weakDText}. Mohon dukungan ${homeAdvice} agar kelancaran semakin meningkat.`,
            `Semangat belajar Ananda perlu terus didampingi secara sabar. Perbanyak latihan harian khususnya pada ${weakDText} serta penguatan ${weakCText} agar kemampuan berkembang bertahap.`,
            `Ananda cukup berusaha mengikuti ${lvl}, tetapi masih membutuhkan pendampingan intensif pada ${weakDText}. Latihan singkat namun konsisten setiap hari di rumah akan sangat membantu.`,
        ],
        CD_DOM_D: [
            `Ananda masih membutuhkan pendampingan intensif dan pengulangan bertahap pada ${lvl}, khususnya pada ${weakDText}. Mari terus beri motivasi positif disertai ${homeAdvice}.`,
            `Perkembangan Ananda pada ${lvl} memerlukan perhatian khusus bersama guru dan orang tua, terutama pada ${weakDText}. Dengan kesabaran dan latihan rutin harian, InsyaAllah Ananda segera berkembang.`,
            `Tetap semangat Ananda dalam berlatih ${lvl}. Fokuskan pendampingan harian di rumah pada ${weakDText} secara perlahan agar rasa percaya diri dan kelancaran Ananda tumbuh baik.`,
        ],
        ABC_HIGH: [
            `Alhamdulillah, capaian Ananda pada ${lvl} secara keseluruhan sangat baik, terutama pada ${strongText}. Perlu sedikit latihan tambahan di ${weakCText} agar semua aspek merata unggul.`,
            `MasyaAllah, perkembangan Ananda pada ${lvl} sangat menggembirakan dengan keunggulan di ${strongText}. Fokuskan pengulangan pada ${weakCText} melalui ${homeAdvice} agar ${nextStep}.`,
            `Ananda menunjukkan penguasaan yang baik hingga sangat baik di sebagian besar ${lvl}. Dengan muroja'ah rutin pada ${weakCText}, InsyaAllah seluruh capaian akan makin mantap.`,
            `Prestasi Ananda pada ${strongText} sangat baik dan membanggakan. Tingkatkan kembali kelancaran pada ${weakCText} agar tidak ada materi yang tertinggal.`,
        ],
        ABC_MID: [
            `Perkembangan Ananda pada ${lvl} cukup baik dan dinamis, dengan keunggulan pada ${strongText}. Perlu konsistensi latihan pada ${weakCText} agar seluruh materi semakin lancar.`,
            `Alhamdulillah, Ananda sudah unggul di ${strongText} dan lancar di beberapa poin lain. Mohon dukungan ${homeAdvice} untuk mengejar kelancaran pada ${weakCText}.`,
            `Ananda memiliki potensi baik di ${lvl} sebagaimana tampak pada ${strongText}. Pertahankan semangat belajar sambil rutin mengulang ${weakCText} agar hasilnya makin merata.`,
            `Capaian Ananda pada ${lvl} terus berkembang. Apresiasi atas hasil baik di ${strongText}, dan mari perkuat ${weakCText} melalui pengulangan teratur setiap hari.`,
        ],
        ABD_MIX: [
            `Ananda menunjukkan potensi sangat baik pada ${strongText}, namun terdapat materi yang memerlukan bimbingan intensif yaitu ${weakDText}. Mohon dukungan ${homeAdvice} agar segera seimbang.`,
            `Alhamdulillah, sebagian besar capaian ${lvl} Ananda sudah baik hingga sangat baik. Fokus pendampingan saat ini adalah memperkuat ${weakDText} secara bertahap agar tidak tertinggal.`,
            `Kemampuan Ananda pada ${strongText} sangat membanggakan. Perlu perhatian khusus dan pengulangan rutin di rumah pada ${weakDText} agar seluruh poin pada ${lvl} tuntas optimal.`,
        ],
        ACD_MIX: [
            `Ananda memiliki keunggulan jelas pada ${strongText} sebagai modal semangat belajar. Namun masih diperlukan bimbingan terarah dan latihan rutin pada ${weakCDText}.`,
            `Alhamdulillah, Ananda mampu unggul pada ${strongText}. Mohon kerja sama pendampingan ${homeAdvice} untuk mengejar penguasaan pada ${weakCDText} secara bertahap.`,
            `Potensi Ananda terlihat baik pada ${strongText}, sementara ${weakCDText} masih perlu pengulangan intensif. InsyaAllah dengan latihan sabar dan konsisten, hasilnya segera meningkat.`,
        ],
        BCD_MID: [
            `Ananda sudah menunjukkan kemampuan baik pada ${strongText}, namun masih memerlukan latihan rutin di ${weakCText} serta bimbingan intensif pada ${weakDText}.`,
            `Perkembangan Ananda pada ${lvl} sudah tampak baik di ${strongText}. Perlu pendampingan lebih konsisten melalui ${homeAdvice}, khususnya untuk menguatkan ${weakDText}.`,
            `Capaian Ananda pada ${strongText} cukup membesarkan hati. Mari dampingi lebih intensif pada ${weakDText} dan rutin mengulang ${weakCText} agar kemampuan meningkat merata.`,
        ],
        BCD_LOW: [
            `Ananda masih memerlukan pendampingan rutin dan bertahap pada ${lvl}, terutama pada ${weakDText}. Pertahankan modal baik di ${strongText} serta perbanyak ${homeAdvice}.`,
            `Semangat belajar Ananda pada ${lvl} perlu terus dikuatkan. Mohon dukungan latihan harian di rumah, khususnya bimbingan intensif pada ${weakCDText} agar kelancaran segera meningkat.`,
            `Ananda sudah mulai menguasai ${strongText}, namun sebagian besar materi seperti ${weakCDText} masih membutuhkan pengulangan intensif bersama guru dan orang tua.`,
        ],
        ABCD_HIGH: [
            `Capaian Ananda pada ${lvl} cukup variatif dengan keunggulan menonjol pada ${strongText}. Perlu pendampingan khusus pada ${weakDText} agar seluruh materi berkembang seimbang.`,
            `Alhamdulillah, Ananda memiliki potensi sangat baik di ${strongText}. Fokus evaluasi saat ini adalah mendampingi ${weakDText} melalui ${homeAdvice} supaya tidak tertinggal.`,
            `Ananda sudah tampil unggul pada ${strongText}, namun masih terdapat ketimpangan pada ${weakDText}. Dengan latihan terarah di rumah, InsyaAllah capaian ${lvl} segera merata baik.`,
        ],
        ABCD_LOW: [
            `Ananda memiliki modal baik pada ${strongText}, namun masih membutuhkan pendampingan menyeluruh pada ${weakCDText}. Mohon sinergi ${homeAdvice} secara rutin dan sabar.`,
            `Potensi Ananda sudah terlihat pada ${strongText}, tetapi sebagian materi seperti ${weakCDText} perlu pengulangan intensif. Terus beri semangat agar kemajuan Ananda semakin konsisten.`,
            `Ananda sedang berproses dengan beragam capaian di ${lvl}. Pertahankan hal baik di ${strongText} dan fokuskan bimbingan harian pada ${weakCDText} agar kelancaran segera meningkat.`,
        ],
    };

    const candidates = templates[profile] || [
        `Alhamdulillah, perkembangan Ananda pada ${lvl} terus berjalan. Terus jaga semangat mengaji dan ${homeAdvice} agar capaian semakin optimal.`,
    ];

    let note = pick(candidates, seed);

    const pureProfiles = ['ALL_A', 'ALL_B', 'ALL_C', 'ALL_D', 'SINGLE_A', 'SINGLE_B', 'SINGLE_C', 'SINGLE_D'];
    if (asymmetryHint && !pureProfiles.includes(profile)) {
        const withAsymmetry = `${note} ${asymmetryHint}`;
        if (withAsymmetry.length <= MAX_AUTO_LENGTH) {
            note = withAsymmetry;
        }
    }

    return enforceCleanLength(note, MAX_AUTO_LENGTH);
}

/**
 * Analyze scored rubric items and generate a tailored Indonesian pedagogical note.
 *
 * @param {Array<{title?: string, category?: string, grade?: string}>} items
 * @param {{studentId?: number|string, levelId?: number|string, levelName?: string, semester?: string, variant?: number}} context
 */
export function analyzeAndGenerateQuranNote(items = [], context = {}) {
    const scored = [];
    const counts = { A: 0, B: 0, C: 0, D: 0 };
    const byCategory = {};
    const levelName = String(context.levelName || '').trim();

    for (const item of items) {
        if (!item) continue;
        const grade = String(item.grade || '').trim().toUpperCase();
        if (!GRADE_POINTS[grade]) continue;

        const category = String(item.category || 'materi');
        const title = String(item.title || '').trim();
        const points = GRADE_POINTS[grade];
        const entry = { title, category, grade, points };

        scored.push(entry);
        counts[grade]++;

        if (!byCategory[category]) {
            byCategory[category] = {
                category,
                label: categoryLabel(category, levelName),
                items: [],
                sum: 0,
                count: 0,
                counts: { A: 0, B: 0, C: 0, D: 0 },
                avg: 0,
            };
        }
        byCategory[category].items.push(entry);
        byCategory[category].sum += points;
        byCategory[category].count++;
        byCategory[category].counts[grade]++;
    }

    const total = scored.length;
    const stage = detectStage(levelName);

    if (total === 0) {
        return {
            note: '',
            profile: 'EMPTY',
            profileLabel: 'Belum Dinilai',
            stage,
            stats: { total: 0, A: 0, B: 0, C: 0, D: 0, avg: 0 },
        };
    }

    const sumPoints = counts.A * 4 + counts.B * 3 + counts.C * 2 + counts.D * 1;
    const avg = Math.round((sumPoints / total) * 100) / 100;
    const pctA = counts.A / total;
    const pctB = counts.B / total;
    const pctC = counts.C / total;

    for (const catData of Object.values(byCategory)) {
        catData.avg = Math.round((catData.sum / catData.count) * 100) / 100;
    }

    const materiStats = byCategory.materi || null;
    let hafalanSum = 0;
    let hafalanCount = 0;
    for (const hCat of HAFALAN_CATEGORIES) {
        if (byCategory[hCat]) {
            hafalanSum += byCategory[hCat].sum;
            hafalanCount += byCategory[hCat].count;
        }
    }
    const hafalanAvg = hafalanCount > 0 ? Math.round((hafalanSum / hafalanCount) * 100) / 100 : null;
    const materiAvg = materiStats ? materiStats.avg : null;

    let asymmetry = 'balanced';
    if (materiAvg !== null && hafalanAvg !== null) {
        if (materiAvg >= 3.45 && hafalanAvg <= 2.65 && materiAvg - hafalanAvg >= 0.7) {
            asymmetry = 'materi_strong_hafalan_lag';
        } else if (hafalanAvg >= 3.45 && materiAvg <= 2.65 && hafalanAvg - materiAvg >= 0.7) {
            asymmetry = 'hafalan_strong_materi_lag';
        }
    }

    const [profile, profileLabel] = resolveProfile(counts, total, avg, pctA, pctB, pctC);

    let strongText = describeFocusArea(scored, byCategory, ['A'], levelName, 'strong');
    if (!strongText) {
        strongText = describeFocusArea(scored, byCategory, ['B'], levelName, 'strong');
    }

    const weakBText = dedupeWeakLabel(
        describeFocusArea(scored, byCategory, ['B'], levelName, 'weak'),
        strongText,
        'beberapa materi bernilai B'
    );
    const weakCText = dedupeWeakLabel(
        describeFocusArea(scored, byCategory, ['C'], levelName, 'weak'),
        strongText,
        'beberapa materi yang masih perlu latihan'
    );
    const weakDText = dedupeWeakLabel(
        describeFocusArea(scored, byCategory, ['D'], levelName, 'weak'),
        strongText,
        'beberapa materi yang membutuhkan bimbingan khusus'
    );
    const weakCDText = dedupeWeakLabel(
        describeFocusArea(scored, byCategory, ['D', 'C'], levelName, 'weak'),
        strongText,
        'beberapa materi yang masih perlu pendampingan'
    );

    const singleItemLabel =
        total === 1 ? formatItemLabel(scored[0].title, scored[0].category, levelName) : '';

    const seed = computeSeed(
        String(context.studentId ?? '0'),
        String(context.levelId ?? '0'),
        String(context.semester ?? 'ganjil'),
        profile,
        Number(context.variant ?? 0)
    );

    const note = composeNote({
        profile,
        stageContext: stageDescriptors(stage, levelName),
        asymmetry,
        strongText,
        weakBText,
        weakCText,
        weakDText,
        weakCDText,
        singleItemLabel,
        seed,
    });

    return {
        note,
        profile,
        profileLabel,
        stage,
        stats: {
            total,
            A: counts.A,
            B: counts.B,
            C: counts.C,
            D: counts.D,
            avg,
        },
    };
}

/**
 * Check if an existing saved teacher note matches one of the auto-generated variants
 * for the current scores (used to keep auto-sync seamlessly active across reloads without
 * overwriting custom hand-written notes).
 */
export function findMatchingAutoVariant(existingNote, items, context = {}, maxVariants = 4) {
    const trimmed = String(existingNote || '').trim();
    if (!trimmed) return 0;

    for (let v = 0; v < maxVariants; v++) {
        const res = analyzeAndGenerateQuranNote(items, { ...context, variant: v });
        if (res.note && res.note.trim() === trimmed) {
            return v;
        }
    }
    return -1;
}
