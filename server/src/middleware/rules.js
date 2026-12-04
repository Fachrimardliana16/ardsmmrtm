/**
 * Request validation rules — mirrors TRD §3 payload contracts.
 *
 * Daftar rank, tipe kapal, dan dokumen diambil dari katalog bersama
 * (src/data/catalog.js) supaya form publik, admin console, dan validasi
 * server tidak pernah berbeda isi.
 */

const { RANKS, VESSEL_TYPES, DOCUMENTS, DEPARTMENTS } = require('../data/catalog');

const DEFAULT_CERTIFICATIONS = DOCUMENTS;

const seafarerRules = {
    name: { label: 'Full name', required: true, minLength: 3, maxLength: 120 },
    email: { label: 'Email', required: true, type: 'email', maxLength: 160 },
    phone: {
        label: 'Phone / WhatsApp',
        required: true,
        minLength: 7,
        maxLength: 24,
        pattern: /^[+()\d\s-]+$/,
        patternMessage: 'Phone number may only contain digits, spaces, +, -, and parentheses.'
    },
    applied_rank: { label: 'Applied rank', required: true, enum: RANKS },
    department: {
        label: 'Department',
        required: false,
        enum: DEPARTMENTS.map((dept) => dept.key)
    },
    vessel_experience: { label: 'Vessel experience', required: false, enum: VESSEL_TYPES },
    certifications: { label: 'Valid documents', required: false, type: 'array' }
};

const principalRules = {
    company_name: { label: 'Company name', required: true, minLength: 2, maxLength: 160 },
    email: { label: 'Contact email', required: true, type: 'email', maxLength: 160 },
    vessel_type: { label: 'Vessel type', required: true, enum: VESSEL_TYPES },
    joining_date: { label: 'Joining date', required: true, type: 'date' },
    required_ranks: { label: 'Required ranks', required: true, minLength: 5, maxLength: 2000 },
    contract_duration: { label: 'Contract duration', required: false, maxLength: 60 },
    flag_state: { label: 'Flag state', required: false, maxLength: 80 }
};

const contactRules = {
    name: { label: 'Full name', required: true, minLength: 2, maxLength: 120 },
    email: { label: 'Email', required: true, type: 'email', maxLength: 160 },
    message: { label: 'Message', required: true, minLength: 10, maxLength: 4000 }
};

const newsletterRules = {
    email: { label: 'Email', required: true, type: 'email', maxLength: 160 }
};

module.exports = {
    RANKS,
    VESSEL_TYPES,
    DOCUMENTS,
    DEFAULT_CERTIFICATIONS,
    seafarerRules,
    principalRules,
    contactRules,
    newsletterRules
};
