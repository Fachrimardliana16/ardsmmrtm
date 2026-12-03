/**
 * Ardson Maritime — fallback konten dinamis.
 *
 * Dimuat SEBELUM js/site.js. Semua teks di sini HANYA dipakai ketika data
 * dari database kosong. Jadi operator bisa mengosongkan sebuah section di
 * admin panel dan halaman tetap terbaca, bukan bolong.
 *
 * Aturan: nilai di sini adalah teks cadangan, bukan data asli. Begitu admin
 * mengisi field-nya, yang tampil adalah isi database.
 */
(function (global) {
    'use strict';

    const TBC = 'To be confirmed';

    global.ARD_FALLBACK = {
        // ---- Identitas situs ----
        site: {
            name: 'Welcome to Ardson Maritime',
            tagline: 'Career Center',
            description: 'Indonesian maritime manning agency connecting qualified seafarers with trusted employers. Content is being finalised and will be published here shortly.',
            email: '—',
            phone: '—',
            address: TBC,
            hours: TBC
        },

        // ---- Hero ----
        hero: {
            eyebrow: 'Deck & Engine Department',
            title: 'Welcome to',
            title_accent: 'Ardson Maritime',
            lede: 'Connecting qualified seafarers with trusted maritime employers. Full details are being finalised — register your profile and our crewing team will contact you when matching vacancies open.',
            badge_title: 'Registration open',
            badge_text: 'No fee for seafarers'
        },

        // ---- Gambar cadangan bila belum diisi ----
        // Unsplash Source membuat URL acak dari kata kunci maritim, jadi
        // gambar tetap muncul tanpa perlu menyimpan berkas apa pun.
        images: {
            audienceSeafarers: 'https://images.unsplash.com/photo-1544620347-c4fd4a3d5957?auto=format&fit=crop&q=80&w=900',
            audiencePrincipals: 'https://images.unsplash.com/photo-1559136555-9303baea8ebd?auto=format&fit=crop&q=80&w=900',
            training: 'https://images.unsplash.com/photo-1516214104703-d870798883c5?auto=format&fit=crop&q=80&w=1200',
            about: 'https://images.unsplash.com/photo-1494412574643-ff11b0a5c1c3?auto=format&fit=crop&q=80&w=1000'
        },

        // ---- Section "Choose your path" (section 2) ----
        audience: {
            eyebrow: 'Get started',
            title: 'Choose your path',
            lede: 'Registration is open for both seafarers and principals.',
            items: [
                {
                    key: 'seafarers',
                    tag: 'For seafarers',
                    title: 'Seafarer registration',
                    text: 'Create a free profile with your rank, vessel experience, and documents. Our crewing team reviews every application before proposing it to a principal.',
                    image: '',
                    bullets: ['Free application, no recruitment fees', 'Deck and Engine departments only'],
                    primary_label: 'Apply as Seafarer',
                    secondary_label: 'How registration works',
                    secondary_href: 'seafarers.html'
                },
                {
                    key: 'principals',
                    tag: 'For principals',
                    title: 'Crew requirements',
                    text: 'Send your crewing specification and receive a screened shortlist. Documents, sea service, and medical fitness are verified before proposal.',
                    image: '',
                    bullets: ['Screened candidates', 'STCW 2010 and MLC 2006 compliant'],
                    primary_label: 'Submit crew request',
                    secondary_label: 'See crewing services',
                    secondary_href: 'principals.html'
                }
            ]
        },

        // ---- Trust strip (section 3) ----
        trust: {
            eyebrow: 'Compliance',
            title: 'Verified at every step',
            items: [
                { title: 'Document verification', text: 'Certificates and sea service are checked before any proposal.' },
                { title: 'STCW 2010', text: 'Training aligned with the Manila amendments.' },
                { title: 'MLC 2006', text: 'Zero-fee recruitment for seafarers.' },
                { title: 'Global network', text: 'Principals across Asia, Europe, and the Middle East.' }
            ]
        },

        // ---- Training (section 5) ----
        training: {
            eyebrow: 'Professional development',
            title: 'Training and certification',
            lede: 'Guidance to keep your qualifications aligned with flag state and principal requirements.',
            link_label: 'All programmes',
            link_href: 'training.html',
            items: [
                { num: '01', title: 'Safety readiness & STCW', text: TBC, link_label: 'Explore programme', link_href: 'training.html#stcw' },
                { num: '02', title: 'Tanker & special certificates', text: TBC, link_label: 'Explore programme', link_href: 'training.html#tanker' },
                { num: '03', title: 'Maritime English & Marlins', text: TBC, link_label: 'Explore programme', link_href: 'training.html#english' }
            ]
        },

        // ---- Artikel ----
        insights: {
            eyebrow: 'Maritime insight',
            title: 'Guides and updates',
            lede: 'Articles will appear here once published.'
        },

        // ---- Lowongan ----
        jobs: {
            eyebrow: 'Open vacancies',
            title: 'Current positions',
            lede: 'No vacancies are published right now. Register your profile and our crewing team will contact you when a matching position opens.',
            empty_title: 'No vacancies published yet',
            empty_text: 'Register your profile and our crewing team will reach out when a matching position opens.'
        },

        // ---- About (section 6) ----
        about: {
            eyebrow: 'About us',
            title: 'Built for seafarers and principals',
            lede: 'Company details are being finalised and will be published here shortly.',
            facts: [
                { key: 'Head office', val: TBC },
                { key: 'Working hours', val: TBC },
                { key: 'Email', val: TBC },
                { key: 'Phone / WhatsApp', val: TBC }
            ]
        },

        // ---- FAQ ----
        faq: {
            eyebrow: 'Before you write',
            title: 'Common questions',
            items: [
                { title: 'Do you charge seafarers a fee?', text: 'No. Placement is paid by the principal.' },
                { title: 'How long does registration take?', text: 'About five minutes; verification within two working days.' }
            ]
        },

        // ---- Steps (seafarers / principals / emergency) ----
        stepsSeafarers: {
            eyebrow: 'The process',
            title: 'How registration works',
            lede: TBC,
            items: []
        },
        stepsPrincipals: {
            eyebrow: 'Engagement model',
            title: 'How a crew request runs',
            lede: TBC,
            items: []
        },
        stepsEmergency: {
            eyebrow: 'How it works',
            title: 'Four steps from gap to gangway',
            lede: TBC,
            items: []
        },

        // ---- Footer ----
        footer: {
            about: 'Ardson Maritime — Indonesian maritime manning agency. Deck and Engine department placement under STCW 2010 and MLC 2006.',
            note: TBC
        },

        tbc: TBC
    };

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = global.ARD_FALLBACK;
    }
})(typeof window !== 'undefined' ? window : globalThis);
