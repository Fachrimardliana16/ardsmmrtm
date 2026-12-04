/**
 * Ardson Maritime — katalog referensi (single source of truth).
 *
 * Dipakai oleh form publik (js/app.js), halaman detail (js/pages.js), admin
 * console (js/admin.js) dan validasi server (src/middleware/rules.js,
 * src/middleware/adminRules.js). Kalau client minta revisi daftar rank /
 * vessel / dokumen, cukup ubah di sini lalu jalankan `node scripts/build.mjs`.
 */

/* ---------------- Department ---------------- */
const DEPARTMENTS = [
    { key: 'deck', label: 'Deck Department' },
    { key: 'engine', label: 'Engine Department' }
];

/* ---------------- Applied rank (rank sementara) ---------------- */
const RANKS_BY_DEPARTMENT = {
    deck: [
        'Master / Captain',
        'Chief Officer',
        'Second Officer',
        'Third Officer',
        'Fourth Officer',
        'Deck Cadet',
        'Bosun',
        'Able Seaman (AB)',
        'Ordinary Seaman (OS)',
        'Deck Rating'
    ],
    engine: [
        'Chief Engineer',
        'Second Engineer',
        'Third Engineer',
        'Fourth Engineer',
        'Fifth Engineer',
        'Engine Cadet',
        'ETO',
        'Electrician',
        'Fitter',
        'Motorman',
        'Oiler',
        'Wiper',
        'Engine Rating'
    ]
};

/* Daftar datar untuk validasi enum di server. */
const RANKS = DEPARTMENTS.reduce(
    (acc, dept) => acc.concat(RANKS_BY_DEPARTMENT[dept.key] || []),
    []
);

/* Rank -> department, dipakai untuk menurunkan kategori vacancy otomatis. */
const RANK_TO_DEPARTMENT = RANKS.reduce((map, rank) => {
    const owner = Object.keys(RANKS_BY_DEPARTMENT).find((key) =>
        RANKS_BY_DEPARTMENT[key].includes(rank)
    );
    if (owner) map[rank] = owner;
    return map;
}, {});

function departmentOfRank(rank) {
    return RANK_TO_DEPARTMENT[String(rank || '').trim()] || '';
}

/* ---------------- Vessel type experience ---------------- */
const VESSEL_TYPES = [
    'Container Vessel',
    'Bulk Carrier',
    'General Cargo',
    'Oil / Product Tanker',
    'Chemical Tanker',
    'LNG / LPG Carrier',
    'Offshore Vessel',
    'Tugboat',
    'Supply Vessel (PSV / AHTS)',
    'Passenger / Cruise Ship',
    'Ferry / Ro-Ro',
    'Yacht',
    'Fishing Vessel',
    'Other Vessel',
    'No Experience'
];

/* ---------------- Valid documents ---------------- */
const DOCUMENTS = [
    "Passport",
    "Seaman's Book",
    'BST (Basic Safety Training)',
    'Medical Certificate (Fit for Sea Service)'
];

module.exports = {
    DEPARTMENTS,
    RANKS_BY_DEPARTMENT,
    RANKS,
    RANK_TO_DEPARTMENT,
    departmentOfRank,
    VESSEL_TYPES,
    DOCUMENTS
};
