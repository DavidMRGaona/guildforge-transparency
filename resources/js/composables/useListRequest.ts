import { ref, type Ref } from 'vue';

/** Why a list did not come: worth another try, or nothing will do but loading the whole page */
export type ListFailure = 'retry' | 'reload';

/** What Inertia calls as the answer comes, or does not */
export interface ListCallbacks {
    onCancelToken: (token: { cancel: () => void }) => void;
    onSuccess: () => void;
    onHttpException: (response: { status: number }) => false;
    onNetworkError: () => false;
    onFinish: (visit: { cancelled: boolean; interrupted: boolean }) => void;
}

/**
 * Asking the server for one list of a page and leaving everything else as it is: whether it is on its
 * way, what went wrong and how to give it up.
 *
 * @param onReload  what to do when another try would get the same
 */
export function useListRequest(onReload?: () => void): {
    asking: Ref<boolean>;
    failure: Ref<ListFailure | null>;
    start: () => ListCallbacks;
    giveUp: () => void;
} {
    const asking = ref(false);
    const failure = ref<ListFailure | null>(null);
    let cancel: (() => void) | null = null;
    let last = 0;

    function fail(kind: ListFailure): void {
        if (kind === 'reload' && onReload) {
            onReload();
        } else {
            failure.value = kind;
        }
    }

    function start(): ListCallbacks {
        const mine = ++last;
        let answered = false;
        // Told here: with `false` Inertia shows nothing over the page
        const failed = (kind: ListFailure): false => {
            answered = true;
            fail(kind);

            return false;
        };

        asking.value = true;
        failure.value = null;

        return {
            onCancelToken: (token): void => {
                cancel = token.cancel;
            },
            onSuccess: (): void => {
                answered = true;
            },
            // No longer a member, or no portal: another try would get the same
            onHttpException: ({ status }): false =>
                failed(status === 429 || status >= 500 ? 'retry' : 'reload'),
            onNetworkError: (): false => failed('retry'),
            onFinish: ({ cancelled, interrupted }): void => {
                // Another request has taken its place already
                if (mine !== last) {
                    return;
                }

                asking.value = false;
                cancel = null;

                // The site has another version since the page was opened: Inertia drops the answer
                // of a list asked for by itself and calls nothing else
                if (!answered && !cancelled && !interrupted) {
                    fail('reload');
                }
            },
        };
    }

    return { asking, failure, start, giveUp: () => cancel?.() };
}
