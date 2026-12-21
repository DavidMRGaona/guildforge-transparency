import { afterEach, vi } from 'vitest';
import type { VNode } from 'vue';
import { config, enableAutoUnmount } from '@vue/test-utils';
import { createI18n } from 'vue-i18n';
import coreEs from '@/locales/es';
import moduleLocales from '../../resources/js/locales';

// Inertia is the core's: its link is replaced by a plain anchor
vi.mock('@inertiajs/vue3', async () => {
    const { defineComponent, h } = await import('vue');

    return {
        Link: defineComponent({
            // Inertia's own name, which the stand-in keeps
            // eslint-disable-next-line vue/multi-word-component-names, vue/no-reserved-component-names
            name: 'Link',
            props: { href: { type: String, required: true } },
            setup(props, { slots }) {
                return (): VNode => h('a', { href: props.href }, slots.default?.());
            },
        }),
    };
});

// The core's texts with the module's on top, in Spanish, as the site loads them
config.global.plugins = [
    createI18n({
        legacy: false,
        locale: 'es',
        fallbackLocale: 'es',
        messages: { es: { ...coreEs, ...moduleLocales.es } },
    }),
];

// Every mounted component is unmounted after its test, attached ones included
enableAutoUnmount(afterEach);
