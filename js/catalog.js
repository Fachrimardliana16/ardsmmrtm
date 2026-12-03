/**
 * Ardson Maritime — katalog referensi untuk sisi browser.
 *
 * DIGENERATE oleh scripts/build.mjs dari server/src/data/catalog.js.
 * Jangan diedit tangan: ubah katalog di server lalu jalankan
 * `node scripts/build.mjs` supaya form publik dan admin console ikut.
 */
(function (global) {
    'use strict';

    const DEPARTMENTS = [
        { key: "deck", label: "Deck Department" },
        { key: "engine", label: "Engine Department" }
    ];

    const RANKS_BY_DEPARTMENT = {
        deck: [
            "Master / Captain",
            "Chief Officer",
            "Second Officer",
            "Third Officer",
            "Fourth Officer",
            "Deck Cadet",
            "Bosun",
            "Able Seaman (AB)",
            "Ordinary Seaman (OS)",
            "Deck Rating"
        ],
        engine: [
            "Chief Engineer",
            "Second Engineer",
            "Third Engineer",
            "Fourth Engineer",
            "Fifth Engineer",
            "Engine Cadet",
            "ETO",
            "Electrician",
            "Fitter",
            "Motorman",
            "Oiler",
            "Wiper",
            "Engine Rating"
        ]
    };

    const VESSEL_TYPES = [
        "Container Vessel",
        "Bulk Carrier",
        "General Cargo",
        "Oil / Product Tanker",
        "Chemical Tanker",
        "LNG / LPG Carrier",
        "Offshore Vessel",
        "Tugboat",
        "Supply Vessel (PSV / AHTS)",
        "Passenger / Cruise Ship",
        "Ferry / Ro-Ro",
        "Yacht",
        "Fishing Vessel",
        "Other Vessel",
        "No Experience"
    ];

    const DOCUMENTS = [
        "Passport",
        "Seaman's Book",
        "BST (Basic Safety Training)",
        "Medical Certificate (Fit for Sea Service)"
    ];

    const RANKS = DEPARTMENTS.reduce(
        (acc, dept) => acc.concat(RANKS_BY_DEPARTMENT[dept.key] || []),
        []
    );

    function departmentOfRank(rank) {
        const target = String(rank || '').trim();
        return (
            DEPARTMENTS.find((dept) => (RANKS_BY_DEPARTMENT[dept.key] || []).includes(target))?.key || ''
        );
    }

    global.ARD_SHIP_CATALOG = {
        DEPARTMENTS,
        RANKS_BY_DEPARTMENT,
        RANKS,
        VESSEL_TYPES,
        DOCUMENTS,
        departmentOfRank
    };

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = global.ARD_SHIP_CATALOG;
    }
})(typeof window !== 'undefined' ? window : globalThis);
