<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Company details. Change them HERE only: the header, footer, pages and search-engine data all use these.
 * An empty value ('') hides the thing it belongs to. After a change run "npm run build" and upload.
 */
class Site extends BaseConfig
{
    public array $comp = [
        'name'        => 'SD Logistics Packers and Movers',
        // One line about the business, shown under the home page heading, in the footer and in the top strip.
        'tagline'     => 'Home and office shifting, car transport, cargo and storage. One team packs, moves and unpacks.',
        // Small text above the home page heading, such as the main services: 'Design · Build · Support'.
        'eyebrow'     => 'Home Shifting · Office Shifting · Car Transport',
        // The kind of business, for search engines: LocalBusiness, ProfessionalService, Store, Restaurant,
        // MedicalBusiness, EducationalOrganization ... (see schema.org). LocalBusiness fits most.
        'schemaType'  => 'MovingCompany',
        'phone'       => '+91 95387 06001',
        'phoneIntl'   => '+919538706001',
        'mail'        => 'info@sdlogisticsindiapackers.com',
        // A second number, shown beside the first on the contact page and in the footer. Empty hides it.
        'phone2'      => '',
        // Number with country code, digits only. Empty hides the WhatsApp button.
        'whatsapp'    => '919538706001',
        // The message a WhatsApp chat starts with.
        'whatsappText' => 'Hello, I would like a quote for shifting.',
        'address'     => 'Ground Floor, Khasra No. 89, 16, 1, 88, 20, 21, 1, Gowshala Road, Krishna Chowk, Gurugram, Haryana 122017',
        'address1'    => 'Ground Floor, Khasra No. 89, 16, 1, 88, 20, 21, 1, Gowshala Road, Krishna Chowk',
        'city'        => 'Gurugram',
        'state'       => 'Haryana',
        'postalCode'  => '122017',
        'country'     => 'IN',
        // Registration numbers, shown in the top bar, the footer and on /certificates/. Empty hides each one.
        // GST: from the GST registration certificate (Form GST REG-06).
        'gstin'       => '06BSMPA4006K1ZY',
        // MSME: the Udyam registration number from the Udyam (MSME) certificate.
        'udyam'       => 'UDYAM-HR-05-0221200',
        // Year the business started: 13/08/2026 on the GST and Udyam certificates. Used only in search-engine data.
        'startYear'   => '2026',
        // Used by search engines. Leave empty if you do not publish prices.
        'priceRange'  => '',
        // Figures shown on the home page. Use only real figures; empty hides them.
        'happyClients' => '',
        'googleRating' => '',
        'googleReviewCount' => '',
        // The main search phrase for the business, used in page titles: 'Interior Designer', 'Dental Clinic' ...
        'homeKeyword' => 'Packers and Movers',
        'locale'      => 'en_IN',

        // Social media links, normally added in the admin panel: ['name' => 'Facebook', 'url' => 'https://...']
        'social' => [],

        // Top menu
        'nav' => [
            ['label' => 'About us', 'href' => '/about-us/'],
            ['label' => 'Services', 'href' => '/services/'],
            ['label' => 'Why choose us', 'href' => '/why-choose-us/'],
            ['label' => 'How it works', 'href' => '/how-it-works/'],
            ['label' => 'Locations', 'href' => '/locations/'],
            ['label' => 'Reviews', 'href' => '/reviews/'],
            ['label' => 'Contact', 'href' => '/contact-us/'],
        ],
        // Footer links
        'footerLinks' => [
            ['label' => 'Why choose us', 'href' => '/why-choose-us/'],
            ['label' => 'How it works', 'href' => '/how-it-works/'],
            ['label' => 'Locations', 'href' => '/locations/'],
            ['label' => 'Reviews', 'href' => '/reviews/'],
            ['label' => 'Photo gallery', 'href' => '/gallery/'],
            ['label' => 'Video gallery', 'href' => '/video-gallery/'],
            ['label' => 'Blog', 'href' => '/blog/'],
            ['label' => 'FAQs', 'href' => '/faqs/'],
            ['label' => 'Privacy policy', 'href' => '/privacy-policy/'],
            ['label' => 'Terms and conditions', 'href' => '/terms-and-conditions/'],
        ],
        // Shown on /video-gallery/: ['id' => 'the part after v= in a YouTube address', 'title' => '...']
        'youtubeVideos' => [],
        // Pages made from content/pages/<name>.md and shown at /<name>/. Add a file there and its name here.
        'contentPages' => ['why-choose-us', 'how-it-works', 'faqs', 'privacy-policy', 'terms-and-conditions'],
    ];
}
