<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import PortalSection from './PortalSection.vue';
import { formatCalendarDay } from '../utils/calendarDay';
import { labelSaysWho } from '../utils/feeWho';
import { formatMoney } from '../utils/money';
import type { MembershipFigures } from '../types/transparency';

/**
 * How many members there are today, saying where the figure comes from, and the fees in force, each
 * in its own currency. A figure this person does not read, or the server could not tell, does not
 * arrive: it is left out rather than shown as a zero, and the section is titled after what is left.
 */
const props = defineProps<{
    figures: MembershipFigures;
}>();

const { t, locale } = useI18n();

const count = computed(() =>
    props.figures.members === null
        ? null
        : new Intl.NumberFormat(locale.value, { useGrouping: 'always' }).format(
              props.figures.members.count
          )
);

const fees = computed(() =>
    props.figures.fees.map((fee) => ({
        ...fee,
        amount: formatMoney(fee.amountCents, fee.currency, locale.value),
        memberType:
            fee.memberType !== null && labelSaysWho(fee.label, fee.memberType)
                ? null
                : fee.memberType,
    }))
);

const both = computed<boolean>(() => props.figures.members !== null && fees.value.length > 0);
const title = computed<string>(() => {
    if (both.value) {
        return t('transparency.figures.title');
    }

    return t(
        props.figures.members === null ? 'transparency.figures.fees' : 'transparency.figures.count'
    );
});
</script>

<template>
    <PortalSection
        heading-id="transparency-figures-title"
        :title="title"
        :intro="t('transparency.figures.asOf', { date: formatCalendarDay(figures.asOf, locale) })"
        data-testid="transparency-figures"
    >
        <div class="mt-4 grid gap-6" :class="{ 'md:grid-cols-[auto_1fr] md:gap-10': both }">
            <!-- The site's search links to each figure (PortalBlockSearchSource on the server) -->
            <div
                v-if="figures.members"
                id="transparency-member-count"
                class="min-w-0 scroll-mt-24 md:max-w-64"
            >
                <p data-testid="transparency-figures-members">
                    <span class="text-4xl font-bold tabular-nums text-base-primary">{{
                        count
                    }}</span>
                    {{ ' ' }}
                    <span class="text-lg text-base-secondary">{{
                        t('transparency.figures.members', figures.members.count)
                    }}</span>
                </p>
                <p class="mt-1 text-sm text-base-secondary">
                    {{ t(`transparency.figures.sources.${figures.members.source}`) }}
                </p>
            </div>

            <div v-if="fees.length > 0" id="transparency-fees" class="min-w-0 scroll-mt-24">
                <h3 v-if="both" class="mb-2 text-base font-semibold text-base-primary">
                    {{ t('transparency.figures.fees') }}
                </h3>
                <ul
                    class="divide-y divide-[var(--color-border)] rounded-md border border-default"
                    role="list"
                >
                    <li
                        v-for="(fee, index) in fees"
                        :key="index"
                        class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 p-3"
                        data-testid="transparency-figures-fee"
                    >
                        <div class="min-w-0">
                            <p class="break-words font-medium text-base-primary">{{ fee.label }}</p>
                            <p
                                v-if="fee.memberType"
                                class="break-words text-sm text-base-secondary"
                            >
                                {{ t('transparency.figures.memberType', { type: fee.memberType }) }}
                            </p>
                        </div>
                        <p class="text-sm text-base-secondary">
                            <span class="text-base font-semibold tabular-nums text-base-primary">{{
                                fee.amount
                            }}</span>
                            · {{ fee.period }}
                        </p>
                    </li>
                </ul>
            </div>
        </div>
    </PortalSection>
</template>
