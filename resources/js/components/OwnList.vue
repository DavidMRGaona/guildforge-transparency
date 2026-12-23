<script setup lang="ts">
import { nextTick, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { buttonClasses } from '@/utils/buttonClasses';
import AnsweredItem from './AnsweredItem.vue';
import type { SentItem } from '../types/transparency';

/**
 * What the member sent to the board, a page at a time: the server cuts the pages, so the list never
 * grows. Turning one asks for this list alone and leaves everything else as it was, a form being
 * written included; the address says which page it is, so it is still there after a reload or an
 * error of the form. The focus stays on the button pressed and the buttons on the same place of the
 * screen, whatever the length of the new page, and which page it is is announced.
 */
const props = defineProps<{
    items: SentItem[];
    page: number;
    pages: number;
    /** Prop of the page it travels in */
    prop: 'documentRequests' | 'agendaProposals';
    /** What its page is called in the address the server is asked at */
    parameter: 'solicitudes' | 'propuestas';
    /** Names its buttons apart from those of another list */
    pagesLabel: string;
    /** The form of the block is on its way to the server */
    sending?: boolean;
    /** Prefix of the test ids of its parts */
    testid: string;
}>();

const { t } = useI18n();

const nav = ref<HTMLElement | null>(null);
const turning = ref(false);
/** Why the page did not come: worth another try, or nothing will do but reloading the whole page */
const failure = ref<'retry' | 'reload' | null>(null);
/** Gives up the page on its way */
let cancel: (() => void) | null = null;

const turnClasses = buttonClasses({ variant: 'outline', size: 'sm' });

function turn(to: number): void {
    if (turning.value || props.sending || to < 1 || to > props.pages) {
        return;
    }

    let answered = false;
    // Told here: with `false` Inertia shows nothing over the page
    const fail = (kind: 'retry' | 'reload'): false => {
        answered = true;
        failure.value = kind;

        return false;
    };

    turning.value = true;
    failure.value = null;
    router.reload({
        only: [props.prop],
        data: { [props.parameter]: to },
        replace: true,
        onCancelToken: (token) => {
            cancel = token.cancel;
        },
        onSuccess: () => {
            answered = true;
        },
        // No longer a member, or no portal: another try would get the same
        onHttpException: ({ status }) => fail(status === 429 || status >= 500 ? 'retry' : 'reload'),
        onNetworkError: () => fail('retry'),
        onFinish: ({ cancelled, interrupted }) => {
            turning.value = false;
            cancel = null;

            // The site has another version since the page was opened. Inertia drops the answer of a
            // reload like this one and calls nothing else. It is not reloaded from here: a form
            // being written would be lost
            if (!answered && !cancelled && !interrupted) {
                failure.value = 'reload';
            }
        },
    });
}

// Something is being sent, and the list will come with it: a page still on its way would cover it
watch(
    () => props.sending,
    (sending) => {
        if (sending) {
            cancel?.();
        }
    }
);

watch(
    () => props.items,
    () => {
        failure.value = null;
    }
);

/** Runs before the new page is drawn: where the buttons were is still to be read */
watch(
    () => props.page,
    async () => {
        const before = turning.value ? nav.value?.getBoundingClientRect().top : undefined;
        await nextTick();
        const after = nav.value?.getBoundingClientRect().top;

        if (before !== undefined && after !== undefined && after !== before) {
            window.scrollBy({ top: after - before, behavior: 'instant' });
        }
    }
);
</script>

<template>
    <div>
        <ul
            class="divide-y divide-[var(--color-border)] rounded-md border border-default"
            :class="{
                // Only when it takes a while: most pages come before it is seen
                'opacity-60 transition-opacity delay-150 motion-reduce:transition-none': turning,
            }"
            role="list"
            :aria-busy="turning"
        >
            <AnsweredItem
                v-for="(item, index) in items"
                :key="item.id"
                :item="item"
                :open="page === 1 && index === 0 && item.response !== null"
                :testid="testid"
            />
        </ul>

        <template v-if="pages > 1">
            <nav
                ref="nav"
                :aria-label="pagesLabel"
                class="mt-3 flex items-center justify-between gap-2"
            >
                <!-- Never `disabled`: the browser would take the focus away from the one pressed -->
                <button
                    type="button"
                    :class="[turnClasses, { 'cursor-not-allowed opacity-50': page <= 1 }]"
                    :aria-disabled="page <= 1"
                    :data-testid="`${testid}-previous`"
                    @click="turn(page - 1)"
                >
                    {{ t('transparency.lists.previous') }}
                </button>
                <p role="status" class="text-center text-sm text-base-secondary">
                    {{ t('transparency.lists.current', { page, pages }) }}
                </p>
                <button
                    type="button"
                    :class="[turnClasses, { 'cursor-not-allowed opacity-50': page >= pages }]"
                    :aria-disabled="page >= pages"
                    :data-testid="`${testid}-next`"
                    @click="turn(page + 1)"
                >
                    {{ t('transparency.lists.next') }}
                </button>
            </nav>
            <p
                role="alert"
                :class="failure ? 'mt-2 text-sm text-error' : 'sr-only'"
                :data-testid="`${testid}-failed`"
            >
                {{ failure ? t(`transparency.lists.${failure}`) : '' }}
            </p>
        </template>
    </div>
</template>
