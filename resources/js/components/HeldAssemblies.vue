<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import FoldMark from './FoldMark.vue';
import HeldAssembly from './HeldAssembly.vue';
import PortalSection from './PortalSection.vue';
import { assemblyAnchor } from '../utils/assemblyAnchor';
import type { HeldAssemblies } from '../types/transparency';

/**
 * «Asambleas celebradas»: the latest one in full and the earlier ones folded by year, newest first
 * (the server groups and sorts them). Each year is the browser's own disclosure (`details`), so it
 * opens with the keyboard, is announced as folded or not and is found by the page's search.
 */
const props = defineProps<{
    held: HeldAssemblies;
    updatedOn?: string;
}>();

const { t } = useI18n();
const list = ref<HTMLElement | null>(null);

/**
 * An address may name an earlier assembly (the site's search links to each one), and nothing can
 * scroll to what is folded: its year is opened first.
 */
async function openNamedYear(): Promise<void> {
    const anchor = window.location.hash.slice(1);
    const year = props.held.earlier.find((group) =>
        group.assemblies.some((assembly) => assemblyAnchor(assembly.id) === anchor)
    )?.year;
    const folded = list.value?.querySelector<HTMLDetailsElement>(`details[data-year="${year}"]`);

    if (year === undefined || !folded) {
        return;
    }

    folded.open = true;
    await nextTick();
    document.getElementById(anchor)?.scrollIntoView({ block: 'start', behavior: 'instant' });
}

onMounted(() => {
    void openNamedYear();
    window.addEventListener('hashchange', openNamedYear);
});
onBeforeUnmount(() => window.removeEventListener('hashchange', openNamedYear));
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
                ref="list"
                class="mt-3 divide-y divide-[var(--color-border)] rounded-md border border-default"
            >
                <details
                    v-for="group in held.earlier"
                    :key="group.year"
                    :data-year="group.year"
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
                        <FoldMark />
                    </summary>

                    <div class="border-t border-default p-4">
                        <HeldAssembly
                            v-for="(assembly, index) in group.assemblies"
                            :key="assembly.id"
                            :assembly="assembly"
                            :level="4"
                            :class="{ 'mt-8 border-t border-default pt-8': index > 0 }"
                        />
                    </div>
                </details>
            </div>
        </div>
    </PortalSection>
</template>
