import { afterEach, vi } from 'vitest';
import type { VNode } from 'vue';
import { config, enableAutoUnmount } from '@vue/test-utils';
import { createI18n } from 'vue-i18n';
import coreEs from '@/locales/es';
import moduleLocales from '../../resources/js/locales';

// Inertia is the core's: its link is replaced by a plain anchor
vi.mock('@inertiajs/vue3', async () => {
    const { defineComponent, h, reactive } = await import('vue');

    // What the pages ask of Inertia is recorded here, for the tests to read and drive
    const page = reactive<{ url: string; props: { flash: Record<string, string | undefined> } }>({
        url: '/',
        props: { flash: {} },
    });
    const posts: { url: string; options: Record<string, unknown> }[] = [];
    const forms: Record<string, unknown>[] = [];
    const reloads: Record<string, unknown>[] = [];
    const visits: Record<string, unknown>[] = [];

    return {
        __page: page,
        __posts: posts,
        __forms: forms,
        __reloads: reloads,
        __visits: visits,
        router: {
            reload: (options: Record<string, unknown>): void => {
                reloads.push(options);
            },
            get: (url: string, _data: unknown, options: Record<string, unknown>): void => {
                visits.push({ url, ...options });
            },
        },
        usePage: (): typeof page => page,
        // The form helper, as far as the pages use it: reactive fields, errors and a recording post()
        useForm: <T extends Record<string, unknown>>(data: T): T & Record<string, unknown> => {
            const fields = reactive({ ...data }) as T & Record<string, unknown>;
            const form = Object.assign(fields, {
                errors: reactive<Record<string, string>>({}),
                processing: false,
                reset: (): void => {
                    Object.assign(fields, data);
                },
                clearErrors: (): void => {
                    for (const key of Object.keys(form.errors)) {
                        delete form.errors[key];
                    }
                },
                post: (url: string, options: Record<string, unknown> = {}): void => {
                    posts.push({ url, options });
                },
            });
            forms.push(form);

            return form;
        },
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

// The help button asks the server which guides the person may read: a mark naming its guide
vi.mock('@/components/knowledge/HelpLink.vue', async () => {
    const { h } = await import('vue');
    const HelpLink = (props: { guide: string; label?: string }): VNode =>
        h(
            'span',
            { 'data-testid': 'help-link', 'data-guide': props.guide, 'aria-label': props.label },
            '?'
        );
    HelpLink.props = ['guide', 'label'];

    return { default: HelpLink };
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
