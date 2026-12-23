<script setup lang="ts">
import { computed, ref, useId } from 'vue';
import { Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { buttonClasses } from '@/utils/buttonClasses';
import DocumentItem from './DocumentItem.vue';
import { documentsAddress } from '../utils/documentsAddress';
import type { PortalDocumentsSummary } from '../types/transparency';

/**
 * The documents of the portal when they are many: the latest ones and how many there are of each
 * type, always about as tall. Every type, and the button, lead to the page that has them all.
 */
const props = defineProps<{
    summary: PortalDocumentsSummary;
    /** `/transparencia/documentos` */
    url: string;
}>();

/** Types on show until somebody asks for the rest */
const FIRST_TYPES = 8;

const { t } = useI18n();
const typesId = useId();
const expanded = ref(false);

const hidden = computed(() => Math.max(0, props.summary.types.length - FIRST_TYPES));
const types = computed(() =>
    expanded.value ? props.summary.types : props.summary.types.slice(0, FIRST_TYPES)
);
</script>

<template>
    <div class="mt-4 space-y-6" data-testid="transparency-documents-summary">
        <div class="grid items-start gap-6 lg:grid-cols-2">
            <section
                aria-labelledby="transparency-documents-latest"
                class="min-w-0 overflow-hidden rounded-md border border-default"
            >
                <h3
                    id="transparency-documents-latest"
                    class="border-b border-default px-4 py-3 text-lg font-semibold text-base-primary sm:px-6"
                >
                    {{ t('transparency.documents.latest') }}
                </h3>
                <ul class="divide-y divide-[var(--color-border)]" role="list">
                    <DocumentItem
                        v-for="document in summary.latest"
                        :key="document.id"
                        :document="document"
                    />
                </ul>
            </section>

            <section
                aria-labelledby="transparency-documents-types"
                class="min-w-0 overflow-hidden rounded-md border border-default"
            >
                <h3
                    id="transparency-documents-types"
                    class="border-b border-default px-4 py-3 text-lg font-semibold text-base-primary sm:px-6"
                >
                    {{ t('transparency.documents.byType') }}
                </h3>
                <ul :id="typesId" class="grid gap-x-4 px-2 py-2 sm:grid-cols-2 sm:px-4" role="list">
                    <li v-for="type in types" :key="type.type" class="min-w-0">
                        <Link
                            :href="documentsAddress(url, { type: type.type })"
                            class="flex min-h-[44px] items-center justify-between gap-3 rounded-md px-2 py-2 text-base-primary hover:bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
                            data-testid="transparency-documents-type"
                        >
                            <span class="min-w-0 break-words">{{ type.label }}</span>
                            <span
                                class="shrink-0 text-sm tabular-nums text-base-secondary"
                                aria-hidden="true"
                                >{{ type.count }}</span
                            >
                            <span class="sr-only">{{
                                t('transparency.documents.count', { count: type.count }, type.count)
                            }}</span>
                        </Link>
                    </li>
                </ul>
                <div v-if="hidden > 0" class="px-4 pb-4 sm:px-6">
                    <button
                        type="button"
                        :class="buttonClasses({ variant: 'outline', size: 'sm' })"
                        :aria-expanded="expanded"
                        :aria-controls="typesId"
                        data-testid="transparency-documents-more-types"
                        @click="expanded = !expanded"
                    >
                        {{
                            expanded
                                ? t('transparency.documents.fewerTypes')
                                : t('transparency.documents.moreTypes', { count: hidden }, hidden)
                        }}
                    </button>
                </div>
            </section>
        </div>

        <Link
            :href="url"
            :class="buttonClasses({ variant: 'outline' })"
            data-testid="transparency-documents-all"
        >
            {{ t('transparency.documents.all', { count: summary.total }) }}
        </Link>
    </div>
</template>
