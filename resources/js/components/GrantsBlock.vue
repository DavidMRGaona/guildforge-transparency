<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { PortalGrantYear } from '../types/transparency';

/**
 * «Subvenciones y ayudas públicas»: the grants received, one group per year, newest first (the
 * server sends them in that order). Amounts arrive as whole euro cents and are drawn in euros with
 * the site's language format. The resolution is linked only when the server sent an address, which
 * it does only for a published document.
 */
const props = defineProps<{
    years: PortalGrantYear[];
}>();

const { t, locale } = useI18n();

const euros = computed(
    () =>
        new Intl.NumberFormat(locale.value, {
            style: 'currency',
            currency: 'EUR',
            useGrouping: 'always',
        })
);

function money(cents: number): string {
    return euros.value.format(cents / 100);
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
        })),
    }))
);
</script>

<template>
    <section
        aria-labelledby="transparency-grants-title"
        class="rounded-lg bg-surface p-4 shadow-sm sm:p-6 dark:shadow-depth"
        data-testid="transparency-grants"
    >
        <h2 id="transparency-grants-title" class="text-xl font-semibold text-base-primary">
            {{ t('transparency.grants.title') }}
        </h2>
        <p class="mt-1 text-sm text-base-secondary">{{ t('transparency.grants.intro') }}</p>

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
                    class="mt-2 divide-y divide-default rounded-md border border-default"
                    role="list"
                >
                    <li
                        v-for="grant in group.rows"
                        :key="grant.id"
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
                        <dl class="shrink-0 text-sm sm:text-right">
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
                        </dl>
                    </li>
                </ul>
            </div>
        </div>
    </section>
</template>
