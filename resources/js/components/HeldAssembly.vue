<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import AssemblyCard from './AssemblyCard.vue';
import MinutesApproval from './MinutesApproval.vue';
import { formatFileSize } from '../utils/fileSize';
import type { AssemblyMinutes, HeldAssembly } from '../types/transparency';

/**
 * One assembly already held, drawn like the next one, with its minutes in the box: what people come
 * for, so they stand out there. Without published minutes it only says they are not available yet,
 * since the server tells nothing else. Files are plain links to the site's own download route.
 */
defineProps<{
    assembly: HeldAssembly;
    /** Heading level of its title; its parts take the next one */
    level: 3 | 4;
}>();

const { t, locale } = useI18n();

function fileLabel(minutes: AssemblyMinutes): string {
    return t('transparency.documents.file', {
        kind: minutes.kind,
        size: formatFileSize(minutes.bytes, locale.value),
    });
}
</script>

<template>
    <AssemblyCard
        v-slot="{ partTag }"
        :assembly="assembly"
        :at="assembly.heldAt"
        :level="level"
        data-testid="transparency-held-assembly"
    >
        <div class="rounded-md bg-muted p-3">
            <component :is="partTag" class="text-base font-semibold text-base-primary">
                {{ t('transparency.heldAssemblies.minutes', assembly.minutes.length) }}
            </component>
            <p
                v-if="assembly.minutes.length === 0"
                class="mt-1 text-base-secondary"
                data-testid="transparency-held-no-minutes"
            >
                {{ t('transparency.heldAssemblies.noMinutes') }}
            </p>
            <ul v-else class="mt-1 space-y-4" role="list">
                <li
                    v-for="minutes in assembly.minutes"
                    :key="minutes.id"
                    data-testid="transparency-held-minutes"
                >
                    <a
                        :href="minutes.url"
                        class="break-words rounded-sm font-semibold text-[var(--color-primary-link)] underline underline-offset-2 hover:text-base-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 focus-visible:ring-offset-muted"
                        >{{ minutes.title }}</a
                    >
                    <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1">
                        <span class="text-sm text-base-secondary">{{ fileLabel(minutes) }}</span>
                        <MinutesApproval v-if="minutes.approval" :approval="minutes.approval" />
                    </div>
                </li>
            </ul>
        </div>
    </AssemblyCard>
</template>
