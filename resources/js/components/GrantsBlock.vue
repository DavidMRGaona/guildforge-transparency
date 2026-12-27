<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import PortalSection from './PortalSection.vue';
import { formatCalendarDay } from '../utils/calendarDay';
import { formatMoney } from '../utils/money';
import type { PortalGrantYear } from '../types/transparency';

/**
 * «Subvenciones y ayudas públicas»: the grants received, one group per year, newest first (the
 * server sends them in that order). Amounts arrive as whole euro cents and are drawn in euros with
 * the site's language format. The resolution is linked only when the server sent an address, which
 * it does only for a published document.
 */
const props = defineProps<{
    years: PortalGrantYear[];
    updatedOn?: string;
}>();

const { t, locale } = useI18n();

function money(cents: number): string {
    return formatMoney(cents, 'EUR', locale.value);
}

const groups = computed(() =>
    props.years.map((year) => ({
        ...year,
        awarded: money(year.awardedCents),
        received: year.receivedCents === null ? null : money(year.receivedCents),
        rows: year.grants.map((grant) => ({
            ...grant,
            awarded: money(grant.awardedCents),
            received: grant.receivedCents === null ? null : money(grant.receivedCents),
            returned: grant.returnedCents === null ? null : money(grant.returnedCents),
            asOf:
                grant.amountsAsOf === null
                    ? null
                    : formatCalendarDay(grant.amountsAsOf, locale.value),
        })),
    }))
);
</script>

<template>
    <PortalSection
        heading-id="transparency-grants-title"
        :title="t('transparency.grants.title')"
        :intro="t('transparency.grants.intro')"
        :updated-on="updatedOn"
        data-testid="transparency-grants"
    >
        <div class="mt-4 space-y-6">
            <div v-for="group in groups" :key="group.year" data-testid="transparency-grants-year">
                <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                    <h3 class="text-lg font-semibold text-base-primary">{{ group.year }}</h3>
                    <p class="text-sm font-medium text-base-secondary">
                        <span data-testid="transparency-grants-total-awarded">{{
                            t('transparency.grants.totalAwarded', { amount: group.awarded })
                        }}</span>
                        <template v-if="group.received !== null">
                            ·
                            <span data-testid="transparency-grants-total-received">{{
                                t('transparency.grants.totalReceived', { amount: group.received })
                            }}</span>
                        </template>
                    </p>
                </div>

                <ul
                    class="mt-2 divide-y divide-[var(--color-border)] rounded-md border border-default"
                    role="list"
                >
                    <li
                        v-for="(grant, index) in group.rows"
                        :key="grant.id ?? index"
                        class="flex flex-col gap-1 p-3 sm:flex-row sm:items-start sm:justify-between sm:gap-4"
                        data-testid="transparency-grant"
                    >
                        <div class="min-w-0">
                            <p class="break-words font-medium text-base-primary">
                                {{ grant.purpose }}
                            </p>
                            <p class="break-words text-sm text-base-secondary">
                                {{ grant.grantor }}
                            </p>
                            <a
                                v-if="grant.resolutionUrl"
                                :href="grant.resolutionUrl"
                                :aria-label="
                                    t('transparency.grants.resolution', { purpose: grant.purpose })
                                "
                                class="mt-1 inline-block rounded-sm text-sm text-[var(--color-primary-link)] underline underline-offset-2 hover:text-base-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 focus-visible:ring-offset-surface"
                                >{{ t('transparency.grants.resolutionLink') }}</a
                            >
                        </div>
                        <div class="shrink-0 text-sm sm:text-right">
                            <dl>
                                <div>
                                    <dt class="inline text-base-secondary">
                                        {{ t('transparency.grants.awarded') }}:
                                    </dt>
                                    <dd class="ml-1 inline font-semibold text-base-primary">
                                        {{ grant.awarded }}
                                    </dd>
                                </div>
                                <div v-if="grant.received !== null">
                                    <dt class="inline text-base-secondary">
                                        {{ t('transparency.grants.received') }}:
                                    </dt>
                                    <dd class="ml-1 inline font-semibold text-base-primary">
                                        {{ grant.received }}
                                    </dd>
                                </div>
                                <div
                                    v-if="grant.returned !== null"
                                    data-testid="transparency-grant-returned"
                                >
                                    <dt class="inline text-base-secondary">
                                        {{ t('transparency.grants.returned') }}:
                                    </dt>
                                    <dd class="ml-1 inline font-semibold text-base-primary">
                                        {{ grant.returned }}
                                    </dd>
                                </div>
                            </dl>
                            <p
                                v-if="grant.asOf !== null"
                                class="text-base-muted"
                                data-testid="transparency-grant-as-of"
                            >
                                {{
                                    t(
                                        grant.receivedApart
                                            ? 'transparency.grants.amountsAsOfButReceived'
                                            : 'transparency.grants.amountsAsOf',
                                        { date: grant.asOf }
                                    )
                                }}
                            </p>
                        </div>
                    </li>
                </ul>
            </div>
        </div>
    </PortalSection>
</template>
