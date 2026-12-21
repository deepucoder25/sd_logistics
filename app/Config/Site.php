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
        'name'        => 'Your Company Name',
        // One line about the business, shown under the home page heading, in the footer and in the top strip.
        'tagline'     => 'A short line that says what your business does and for whom.',
        // Small text above the home page heading, such as the main services: 'Design · Build · Support'.
        'eyebrow'     => 'Service one · Service two · Service three',
        // The kind of business, for search engines: LocalBusiness, ProfessionalService, Store, Restaurant,
        // MedicalBusiness, EducationalOrganization ... (see schema.org). LocalBusiness fits most.
        'schemaType'  => 'LocalBusiness',
        'phone'       => '+91 90000 00000',
        'phoneIntl'   => '+919000000000',
        'mail'        => 'hello@example.com',
        // A second number, shown beside the first on the contact page and in the footer. Empty hides it.
        'phone2'      => '',
        // Number with country code, digits only. Empty hides the WhatsApp button.
        'whatsapp'    => '919000000000',
        // The message a WhatsApp chat starts with.
        'whatsappText' => 'Hello, I would like to know more about your services.',
        'address'     => 'Shop 1, Example Building, Main Road, Your City',
        'address1'    => 'Shop 1, Example Building, Main Road',
        'city'        => 'Your City',
        'state'       => 'Your State',
        'postalCode'  => '',
        'country'     => 'IN',
        'startYear'   => '2020',
        // Used by search engines. Leave empty if you do not publish prices.
        'priceRange'  => '',
        // Figures shown on the home page. Use only real figures; empty hides them.
        'happyClients' => '500+',
        'googleRating' => '',
        'googleReviewCount' => '',
        // The main search phrase for the business, used in page titles: 'Interior Designer', 'Dental Clinic' ...
        'homeKeyword' => 'Your Main Service',
        'locale'      => 'en_IN',

        // Social media links, normally added in the admin panel: ['name' => 'Facebook', 'url' => 'https://...']
        'social' => [],

        // Top menu
        'nav' => [
            ['label' => 'About us', 'href' => '/about-us/'],
            ['label' => 'Services', 'href' => '/services/'],
            ['label' => 'How it works', 'href' => '/how-it-works/'],
            ['label' => 'Reviews', 'href' => '/reviews/'],
            ['label' => 'Blog', 'href' => '/blog/'],
            ['label' => 'Contact', 'href' => '/contact-us/'],
        ],
        // Footer links
        'footerLinks' => [
            ['label' => 'Why choose us', 'href' => '/why-choose-us/'],
            ['label' => 'How it works', 'href' => '/how-it-works/'],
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
