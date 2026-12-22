<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import HeldAssembly from './HeldAssembly.vue';
import PortalSection from './PortalSection.vue';
import type { HeldAssemblies } from '../types/transparency';

/**
 * «Asambleas celebradas»: the latest one in full and the earlier ones folded by year, newest first
 * (the server groups and sorts them). Each year is the browser's own disclosure (`details`), so it
 * opens with the keyboard, is announced as folded or not and is found by the page's search.
 */
defineProps<{
    held: HeldAssemblies;
    updatedOn?: string;
}>();

const { t } = useI18n();
</script>

<template>
    <PortalSection
        heading-id="transparency-held-assemblies-title"
        :title="t('transparency.heldAssemblies.title')"
        :updated-on="updatedOn"
        data-testid="transparency-held-assemblies"
    >
        <HeldAssembly
            :assembly="held.latest"
            :level="3"
            class="mt-4"
            data-testid="transparency-held-latest"
        />

        <div v-if="held.earlier.length > 0" class="mt-6 border-t border-default pt-6">
            <h3 class="text-lg font-semibold text-base-primary">
                {{ t('transparency.heldAssemblies.earlier') }}
            </h3>

            <div
                class="mt-3 divide-y divide-[var(--color-border)] rounded-md border border-default"
            >
                <details
                    v-for="group in held.earlier"
                    :key="group.year"
                    class="group"
                    data-testid="transparency-held-year"
                >
                    <summary
                        class="flex cursor-pointer list-none items-center justify-between gap-4 rounded-md px-4 py-3 text-base-primary hover:bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary-500 [&::-webkit-details-marker]:hidden"
                    >
                        <span>
                            <span class="font-semibold">{{ group.year }}</span>{{
                                ' ' /* or a screen reader joins the year and the count */
                            }}<span class="ml-1 text-sm text-base-secondary">{{
                                t('transparency.heldAssemblies.count', group.assemblies.length)
                            }}</span>
                        </span>
                        <svg
                            class="h-5 w-5 shrink-0 text-base-secondary transition-transform group-open:rotate-180 motion-reduce:transition-none"
                            viewBox="0 0 20 20"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.5"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            aria-hidden="true"
                        >
                            <path d="m5 7.5 5 5 5-5" />
                        </svg>
                    </summary>

                    <div class="border-t border-default p-4">
                        <HeldAssembly
                            v-for="(assembly, index) in group.assemblies"
                            :key="assembly.id"
                            :assembly="assembly"
                            :level="4"
                            :class="{ 'mt-6 border-t border-default pt-6': index > 0 }"
                        />
                    </div>
                </details>
            </div>
        </div>
    </PortalSection>
</template>
