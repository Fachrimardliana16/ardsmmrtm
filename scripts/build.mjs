#!/usr/bin/env node
/**
 * Ardson Maritime — static page build script.
 *
 * For each entry in pages.json it injects the shared header / footer /
 * modal partials into _partials/shell.html and writes a standalone .html
 * file at the repo root.
 *
 * The page body itself lives in _pages/<slug>.html so the markup stays
 * editable without escaping HTML inside JSON.
 *
 * SEO/GEO metadata (canonical URL, Open Graph type, JSON-LD) is derived
 * from the page entry and the site constants below.
 *
 * It also mirrors server/src/data/catalog.js into js/catalog.js so the
 * browser and the API validate against the same rank / vessel / document
 * lists (single source of truth = the server catalog).
 *
 * Usage (from repo root):  node scripts/build.mjs
 */
import { readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, join } from 'node:path';
import { createRequire } from 'node:module';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const read = (rel) => readFileSync(join(root, rel), 'utf8');
const require = createRequire(import.meta.url);

const SITE_URL = 'https://www.ardsonmaritime.com';
const SITE_NAME = 'Ardson Maritime Career Center';
const ORG_ID = SITE_URL + '/#organization';

const shell = read('_partials/shell.html').trimEnd();
const header = read('_partials/header.html').trimEnd();
const footer = read('_partials/footer.html').trimEnd();
const modals = read('_partials/modals.html').trimEnd();

const pages = JSON.parse(read('pages.json'));

/* ---------- Catalog mirror (server -> browser) ---------- */
const catalog = require('../server/src/data/catalog');

const jsArray = (list, indent) =>
    list.map((item) => indent + JSON.stringify(item)).join(',\n');

const catalogSource = `/**
 * Ardson Maritime — katalog referensi untuk sisi browser.
 *
 * DIGENERATE oleh scripts/build.mjs dari server/src/data/catalog.js.
 * Jangan diedit tangan: ubah katalog di server lalu jalankan
 * \`node scripts/build.mjs\` supaya form publik dan admin console ikut.
 */
(function (global) {
    'use strict';

    const DEPARTMENTS = [
${catalog.DEPARTMENTS.map((d) => `        { key: ${JSON.stringify(d.key)}, label: ${JSON.stringify(d.label)} }`).join(',\n')}
    ];

    const RANKS_BY_DEPARTMENT = {
${Object.keys(catalog.RANKS_BY_DEPARTMENT)
    .map((key) => `        ${key}: [\n${jsArray(catalog.RANKS_BY_DEPARTMENT[key], '            ')}\n        ]`)
    .join(',\n')}
    };

    const VESSEL_TYPES = [
${jsArray(catalog.VESSEL_TYPES, '        ')}
    ];

    const DOCUMENTS = [
${jsArray(catalog.DOCUMENTS, '        ')}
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
`;

writeFileSync(join(root, 'js', 'catalog.js'), catalogSource);

/* ---------- JSON-LD ---------- */
const organisation = {
    '@type': 'Organization',
    '@id': ORG_ID,
    name: SITE_NAME,
    alternateName: 'Ardson Maritime',
    url: SITE_URL,
    description: 'Indonesian maritime manning agency connecting STCW-verified seafarers with international shipowners. Free registration under MLC 2006.',
    email: 'ardsonmaritime@outlook.com',
    telephone: '+628****4485',
    address: {
        '@type': 'PostalAddress',
        streetAddress: 'Purbalingga',
        addressLocality: 'Purbalingga',
        addressRegion: 'Central Java',
        addressCountry: 'ID'
    },
    geo: { '@type': 'GeoCoordinates', latitude: -7.3058, longitude: 109.3654 },
    areaServed: { '@type': 'Place', name: 'Worldwide' },
    knowsAbout: [
        'Maritime recruitment',
        'STCW 2010 certification',
        'Maritime Labour Convention 2006',
        'Crew manning agency',
        'Seafarer placement'
    ],
    sameAs: []
};

const website = {
    '@type': 'WebSite',
    '@id': SITE_URL + '/#website',
    url: SITE_URL,
    name: SITE_NAME,
    inLanguage: 'en',
    publisher: { '@id': ORG_ID }
};

const service = {
    '@type': 'EmploymentAgency',
    '@id': SITE_URL + '/#agency',
    name: SITE_NAME,
    url: SITE_URL,
    telephone: '+628****4485',
    email: 'ardsonmaritime@outlook.com',
    priceRange: 'Free for seafarers',
    address: organisation.address,
    geo: organisation.geo,
    parentOrganization: { '@id': ORG_ID }
};

function breadcrumb(page) {
    const trail = [{ name: 'Home', path: '/' }];
    if (page.crumb) trail.push({ name: page.crumb, path: '/' + page.slug });
    return {
        '@type': 'BreadcrumbList',
        itemListElement: trail.map((item, i) => ({
            '@type': 'ListItem',
            position: i + 1,
            name: item.name,
            item: SITE_URL + item.path
        }))
    };
}

function jsonLd(page) {
    const graph = [organisation, website];
    if (page.slug === 'index' || page.jsonld === 'home') graph.push(service);
    if (page.crumb) graph.push(breadcrumb(page));
    if (page.faq?.length) {
        graph.push({
            '@type': 'FAQPage',
            mainEntity: page.faq.map((q) => ({
                '@type': 'Question',
                name: q.q,
                acceptedAnswer: { '@type': 'Answer', text: q.a }
            }))
        });
    }
    if (page.jsonld === 'article') {
        graph.push({
            '@type': 'CollectionPage',
            name: page.title,
            url: SITE_URL + '/' + page.slug,
            isPartOf: { '@id': SITE_URL + '/#website' }
        });
    }
    return JSON.stringify({ '@context': 'https://schema.org', '@graph': graph }, null, 2)
        .replace(/</g, '\\u003c');
}

/* ---------- Analytics (GA4) ---------- */
/* Set GA4_ID in the environment (or in pages.json as a top-level key) to
   emit the Google Analytics snippet on every page. When unset, nothing is
   emitted, so local builds and previews stay free of analytics traffic. */
const GA4_ID = (process.env.GA4_ID || '').trim();
const GA4_SNIPPET = GA4_ID
    ? `<script async src="https://www.googletagmanager.com/gtag/js?id=${GA4_ID}"></script>
    <script>
        window.dataLayer = window.dataLayer || [];
        function gtag(){dataLayer.push(arguments);}
        gtag('js', new Date());
        gtag('config', '${GA4_ID}');
    </script>`
    : '';

/* ---------- Build ---------- */
const built = [];
for (const page of pages) {
    const main = read(join('_pages', page.slug + '.html')).trimEnd();
    const canonical = SITE_URL + '/' + (page.slug === 'index' ? '' : page.slug);

    const html = shell
        .replaceAll('{{DESC}}', page.desc)
        .replaceAll('{{TITLE}}', page.title)
        .replaceAll('{{PAGE}}', page.page)
        .replaceAll('{{CANONICAL}}', canonical)
        .replaceAll('{{OG_TYPE}}', page.ogType || 'website')
        .replaceAll('{{ROBOTS}}', page.noindex ? 'noindex, nofollow' : 'index, follow, max-image-preview:large')
        .replaceAll('{{JSONLD}}', jsonLd(page))
        .replaceAll('{{GA4_SNIPPET}}', GA4_SNIPPET)
        .replaceAll('{{HEADER}}', header)
        .replaceAll('{{MAIN}}', main)
        .replaceAll('{{FOOTER}}', footer)
        .replaceAll('{{MODALS}}', modals);

    writeFileSync(join(root, page.slug + '.html'), html + '\n');
    built.push(page.slug + '.html');
}

/* ---------- sitemap.xml ---------- */
const today = new Date().toISOString().slice(0, 10);

const homeEntry = `    <url>
        <loc>${SITE_URL}/</loc>
        <lastmod>${today}</lastmod>
        <changefreq>weekly</changefreq>
        <priority>1.0</priority>
    </url>`;

const entries = pages
    // job.html and insight.html are shells whose real URL carries ?id= /
    // ?slug=; listing the empty shell would put a 404-equivalent in the index.
    .filter((p) => !p.noindex && !['job', 'insight'].includes(p.slug))
    .map((p) => {
        const loc = SITE_URL + '/' + p.slug;
        const priority = p.priority ?? '0.7';
        return `    <url>
        <loc>${loc}</loc>
        <lastmod>${today}</lastmod>
        <changefreq>${p.changefreq || 'monthly'}</changefreq>
        <priority>${priority}</priority>
    </url>`;
    });

writeFileSync(join(root, 'sitemap.xml'),
    '<?xml version="1.0" encoding="UTF-8"?>\n' +
    '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n' +
    [homeEntry, ...entries].join('\n') + '\n</urlset>\n');

console.log('Built ' + built.length + ' pages: ' + built.join(', '));
console.log('Wrote sitemap.xml with ' + (entries.length + 1) + ' URLs.');
console.log('Mirrored catalog: ' +
    (catalog.RANKS.length) + ' ranks / ' +
    (catalog.VESSEL_TYPES.length) + ' vessel types / ' +
    (catalog.DOCUMENTS.length) + ' documents.');
