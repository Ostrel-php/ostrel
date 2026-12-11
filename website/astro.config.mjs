import { satteri } from '@astrojs/markdown-satteri';
import starlight from '@astrojs/starlight';
import { defineConfig } from 'astro/config';
import checkLinks from './plugins/check-links.mjs';
import markdownLinks from './plugins/markdown-links.mjs';

const repository = 'https://github.com/Ostrel-php/ostrel';

// See docs/adr/0020-documentation-site.md
export default defineConfig({
    site: 'https://ostrel-php.github.io',
    base: '/ostrel',
    trailingSlash: 'always',
    markdown: {
        processor: satteri({ hastPlugins: [markdownLinks({ repository })] }),
    },
    integrations: [
        starlight({
            title: 'Ostrel',
            description: 'Lightweight and explicit API framework built on Symfony.',
            logo: {
                light: '../docs/assets/logo.svg',
                dark: '../docs/assets/logo-dark.svg',
                replacesTitle: true,
            },
            favicon: '/favicon.svg',
            customCss: ['./src/styles/ostrel.css'],
            // Asides and heading links are only applied to these pages
            markdown: { processedDirs: ['../docs'] },
            social: [{ icon: 'github', label: 'GitHub', href: repository }],
            // The pages are in docs/, next to this project
            editLink: { baseUrl: `${repository}/edit/main/website/` },
            defaultLocale: 'root',
            // See docs/adr/0006-documentation-localization.md
            locales: {
                root: { label: 'English', lang: 'en' },
                fr: { label: 'Français', lang: 'fr' },
                es: { label: 'Español', lang: 'es' },
                it: { label: 'Italiano', lang: 'it' },
                de: { label: 'Deutsch', lang: 'de' },
                'pt-br': { label: 'Português (Brasil)', lang: 'pt-BR' },
            },
            sidebar: [
                {
                    label: 'Start here',
                    translations: { fr: 'Pour commencer', es: 'Para empezar', it: 'Per iniziare', de: 'Erste Schritte', 'pt-BR': 'Comece aqui' },
                    items: ['getting-started'],
                },
                {
                    label: 'Guides',
                    translations: { fr: 'Guides', es: 'Guías', it: 'Guide', de: 'Anleitungen', 'pt-BR': 'Guias' },
                    items: [
                        'guides/routing',
                        'guides/dto-routes',
                        'guides/responses',
                        'guides/errors',
                        'guides/collections',
                        'guides/partial-updates',
                        'guides/openapi',
                        'guides/versioning',
                    ],
                },
                {
                    label: 'Doctrine',
                    items: ['doctrine/entities', 'doctrine/lists'],
                },
                {
                    label: 'Tools',
                    translations: { fr: 'Outils', es: 'Herramientas', it: 'Strumenti', de: 'Werkzeuge', 'pt-BR': 'Ferramentas' },
                    items: ['tools/maker', 'tools/profiler', 'tools/runtimes'],
                },
                {
                    label: 'Cookbook',
                    translations: { fr: 'Recettes', es: 'Recetas', it: 'Ricette', de: 'Rezepte', 'pt-BR': 'Receitas' },
                    items: ['cookbook/authentication', 'cookbook/file-uploads'],
                },
                {
                    label: 'Reference',
                    translations: { fr: 'Référence', es: 'Referencia', it: 'Riferimento', de: 'Referenz', 'pt-BR': 'Referência' },
                    items: ['configuration', 'reference/attributes'],
                },
            ],
        }),
        checkLinks(),
    ],
});
