<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import PortalSection from './PortalSection.vue';
import RulesSearch from './RulesSearch.vue';
import { formatCalendarDay } from '../utils/calendarDay';
import type { RuleBookSummary } from '../types/transparency';

/**
 * «Normas de la asociación», always the portal's first block after the introduction: the statutes
 * and the internal rules in force with their approval date, whether a new version is proposed, and
 * the way to their full text, with a search box over their articles. Whoever is not a member gets
 * only the ones the board makes public.
 */
const props = withDefaults(
    defineProps<{
        rules: RuleBookSummary[];
        /** The search of the rules; without it, no search box */
        searchUrl?: string;
        updatedOn?: string;
        forMembers?: boolean;
    }>(),
    { searchUrl: undefined, updatedOn: undefined, forMembers: true }
);

const { t, locale } = useI18n();

/** Only something in force or proposed has articles to find */
const searchable = computed(() =>
    props.rules.some((rule) => rule.inForce !== null || rule.proposal !== null)
);

function day(value: string | null): string {
    return value === null ? '' : formatCalendarDay(value, locale.value);
}
</script>

<template>
    <PortalSection
        heading-id="transparency-rules-title"
        :title="t('transparency.rules.block.title')"
        :intro="
            t(
                forMembers
                    ? 'transparency.rules.block.subtitle'
                    : 'transparency.rules.block.publicSubtitle'
            )
        "
        :updated-on="updatedOn"
        guide="transparency.site.rules"
        class="border-2 border-primary-500/40"
        data-testid="transparency-rules"
    >
        <RulesSearch
            v-if="searchUrl && searchable"
            :url="searchUrl"
            :for-members="forMembers"
            class="mt-4"
        />

        <ul :class="['mt-4 grid gap-4', { 'md:grid-cols-2': rules.length > 1 }]">
            <li
                v-for="rule in rules"
                :key="rule.kind"
                class="flex flex-col rounded-md bg-muted p-4"
                :data-testid="`transparency-rules-${rule.kind}`"
            >
                <h3 class="text-lg font-semibold text-base-primary">
                    {{ t(`transparency.rules.kinds.${rule.kind}`) }}
                </h3>

                <template v-if="rule.inForce">
                    <p class="mt-1 text-sm text-base-secondary">
                        {{
                            t(`transparency.rules.block.approvedOn.${rule.kind}`, {
                                date: day(rule.inForce.approvedOn),
                            })
                        }}
                    </p>
                    <p v-if="rule.inForce.registeredOn" class="text-sm text-base-secondary">
                        {{
                            t(`transparency.rules.block.registeredOn.${rule.kind}`, {
                                date: day(rule.inForce.registeredOn),
                            })
                        }}
                    </p>
                    <a
                        v-if="rule.inForce.copyUrl"
                        :href="rule.inForce.copyUrl"
                        class="mt-1 self-start text-sm rounded-sm font-medium text-[var(--color-primary-link)] underline underline-offset-2 hover:text-base-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
                        :data-testid="`transparency-rules-copy-${rule.kind}`"
                        >{{ t('transparency.rules.copy') }}</a
                    >
                </template>
                <p v-else class="mt-1 text-sm text-base-muted">
                    {{ t('transparency.rules.block.noneInForce') }}
                </p>

                <p
                    v-if="rule.proposal"
                    class="mt-2 self-start rounded bg-warning-bg px-2 py-1 text-sm font-medium text-base-primary"
                >
                    {{
                        rule.proposal.assemblyOn
                            ? t('transparency.rules.proposedFor', {
                                  date: day(rule.proposal.assemblyOn),
                              })
                            : t('transparency.rules.statuses.proposed')
                    }}
                </p>

                <Link
                    :href="rule.url"
                    class="mt-4 self-start rounded-sm font-medium text-[var(--color-primary-link)] underline underline-offset-2 hover:text-base-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 focus-visible:ring-offset-muted"
                >
                    {{ t(`transparency.rules.block.read.${rule.kind}`) }}
                </Link>
            </li>
        </ul>
    </PortalSection>
</template>
