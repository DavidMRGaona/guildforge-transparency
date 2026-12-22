<script setup lang="ts">
import { computed, nextTick, ref } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import BaseButton from '@/components/ui/BaseButton.vue';
import AnsweredItem from './AnsweredItem.vue';
import CountedField from './CountedField.vue';
import PortalSection from './PortalSection.vue';
import { formatCalendarDay } from '../utils/calendarDay';
import { codePoints } from '../utils/codePoints';
import type {
    AgendaProposal,
    AgendaProposalAssembly,
    AgendaProposalLimits,
    AgendaProposalStatus,
} from '../types/transparency';

/**
 * «Proponer un punto para el orden del día»: the member suggests an item to the board, told which
 * assembly it would be for, and reads below only their own with the board's written answer. It says
 * it is a suggestion and leads to the statutes, which are what sets the procedure.
 */
const props = defineProps<{
    proposals: AgendaProposal[];
    /** Without them none is taken now: only the ones already sent are shown */
    limits?: AgendaProposalLimits;
    url?: string;
    /** The next assembly called, whether or not it still takes them; null with none */
    assembly?: AgendaProposalAssembly | null;
    /** Only with a version of the statutes in force */
    statutesUrl?: string | null;
    updatedOn?: string;
}>();

const { t, locale } = useI18n();

const taken = computed(() => props.limits !== undefined && props.url !== undefined);
const open = ref(false);
const pointField = ref<InstanceType<typeof CountedField> | null>(null);
const form = useForm({ point: '', reason: '' });

const tones: Record<AgendaProposalStatus, 'waiting' | 'yes' | 'no'> = {
    pending: 'waiting',
    accepted: 'yes',
    rejected: 'no',
};

/** Which assembly a proposal sent now is for, and until when */
const destination = computed(() => {
    const next = props.assembly;

    if (!next) {
        return t('transparency.proposals.forComing');
    }

    const named = { assembly: next.name, date: formatCalendarDay(next.day, locale.value) };

    if (next.until === null) {
        return t('transparency.proposals.forNext', named);
    }

    return t(next.open ? 'transparency.proposals.forNextUntil' : 'transparency.proposals.tooLate', {
        ...named,
        until: formatCalendarDay(next.until, locale.value),
    });
});

const tooLong = computed(
    () =>
        codePoints(form.point) > (props.limits?.point ?? 0) ||
        codePoints(form.reason) > (props.limits?.reason ?? 0)
);

function details(proposal: AgendaProposal): string {
    return proposal.assembly === null
        ? t('transparency.proposals.sentForComing', { date: proposal.createdOn })
        : t('transparency.proposals.sentFor', {
              date: proposal.createdOn,
              assembly: proposal.assembly.name,
              day: formatCalendarDay(proposal.assembly.day, locale.value),
          });
}

async function show(): Promise<void> {
    open.value = true;
    await nextTick();
    pointField.value?.focus();
}

function cancel(): void {
    form.reset();
    form.clearErrors();
    open.value = false;
}

function submit(): void {
    if (tooLong.value || props.url === undefined) {
        return;
    }

    form.post(props.url, {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            open.value = false;
        },
    });
}
</script>

<template>
    <PortalSection
        heading-id="transparency-proposals-title"
        :title="t(taken ? 'transparency.proposals.title' : 'transparency.proposals.mineTitle')"
        :intro="t(taken ? 'transparency.proposals.intro' : 'transparency.proposals.closed')"
        :updated-on="updatedOn"
        data-testid="transparency-proposals"
    >
        <template v-if="limits && url">
            <p class="mt-4 text-base text-base-primary" data-testid="transparency-proposal-for">
                {{ destination }}
            </p>
            <p class="mt-2 text-sm text-base-secondary">
                {{ t('transparency.proposals.suggestion') }}
                <Link
                    v-if="statutesUrl"
                    :href="statutesUrl"
                    class="rounded-sm font-medium text-[var(--color-primary-link)] underline underline-offset-2 hover:text-base-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 focus-visible:ring-offset-surface"
                    data-testid="transparency-proposal-statutes"
                    >{{ t('transparency.rules.block.read.statutes') }}</Link
                >
            </p>

            <div v-if="!open" class="mt-4">
                <BaseButton data-testid="transparency-proposal-open" @click="show">
                    {{ t('transparency.proposals.open') }}
                </BaseButton>
            </div>

            <form v-else class="mt-4 space-y-4" novalidate @submit.prevent="submit">
                <CountedField
                    id="proposal-point"
                    ref="pointField"
                    v-model="form.point"
                    name="point"
                    :label="t('transparency.proposals.point')"
                    :limit="limits.point"
                    :error="form.errors.point"
                    :disabled="form.processing"
                />
                <CountedField
                    id="proposal-reason"
                    v-model="form.reason"
                    name="reason"
                    :label="t('transparency.proposals.reason')"
                    :limit="limits.reason"
                    :error="form.errors.reason"
                    :disabled="form.processing"
                    multiline
                />

                <div class="flex flex-wrap gap-3">
                    <BaseButton
                        type="submit"
                        :loading="form.processing"
                        :disabled="tooLong"
                        data-testid="transparency-proposal-send"
                    >
                        {{ t('transparency.proposals.send') }}
                    </BaseButton>
                    <BaseButton variant="ghost" :disabled="form.processing" @click="cancel">
                        {{ t('transparency.form.cancel') }}
                    </BaseButton>
                </div>
            </form>
        </template>

        <div :class="taken ? 'mt-8' : 'mt-4'">
            <h3 v-if="taken" class="text-lg font-semibold text-base-primary">
                {{ t('transparency.proposals.mine') }}
            </h3>
            <p
                v-if="proposals.length === 0"
                class="mt-2 text-base text-base-muted"
                data-testid="transparency-proposals-empty"
            >
                {{ t('transparency.proposals.none') }}
            </p>
            <ul v-else class="mt-3 space-y-4">
                <AnsweredItem
                    v-for="proposal in proposals"
                    :key="proposal.id"
                    :title="proposal.point"
                    :text="proposal.reason"
                    :details="details(proposal)"
                    :status="t(`transparency.proposals.statuses.${proposal.status}`)"
                    :tone="tones[proposal.status]"
                    :response="proposal.response"
                    testid="transparency-proposal"
                />
            </ul>
        </div>
    </PortalSection>
</template>
