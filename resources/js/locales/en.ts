export default {
    transparency: {
        title: 'Transparency',
        portal: {
            subtitle: 'What the association makes available to its members.',
            introduction: 'Introduction',
        },
        documents: {
            title: 'Documents',
            empty: 'No documents have been published yet.',
            fiscalYear: 'Fiscal year {year}',
            file: '{kind}, {size}',
        },
        documentUnavailable: {
            title: 'The document is not available right now',
            body: 'The document could not be opened. Please try again later.',
            back: 'Back to the transparency portal',
        },
        board: {
            title: 'Board of directors',
            since: 'Since {date}',
            profile: 'See the profile of {name}',
        },
        requests: {
            title: 'Ask for documentation',
            intro: 'If you need a document that is not published, ask the board for it. They will answer you in writing.',
            open: 'Ask for documentation',
            document: 'Document you are asking for',
            purpose: 'What you need it for',
            left: '{count} character left | {count} characters left',
            over: '{count} character too many | {count} characters too many',
            noFiles:
                'The portal sends no files: the board answers in writing and, when it applies, publishes the document.',
            send: 'Send the request',
            cancel: 'Cancel',
            mine: 'Your requests',
            none: 'You have not asked for anything yet.',
            response: 'The board’s answer',
            statuses: {
                pending: 'Pending',
                granted: 'Granted',
                rejected: 'Rejected',
            },
        },
        rules: {
            kinds: {
                statutes: 'Statutes',
                internal_rules: 'Internal rules',
            },
            statuses: {
                proposed: 'Proposed',
                in_force: 'In force',
                repealed: 'Repealed',
            },
            proposedFor: 'Proposal for the assembly of {date}',
            copy: 'Certified copy (PDF)',
            block: {
                title: 'Association rules',
                subtitle: 'The statutes and the internal rules the association is governed by.',
                approvedOn: {
                    statutes: 'Approved by the assembly on {date}.',
                    internal_rules: 'Approved by the assembly on {date}.',
                },
                registeredOn: {
                    statutes: 'Inscribed in the register on {date}.',
                    internal_rules: 'Inscribed in the register on {date}.',
                },
                noneInForce: 'No version in force has been published.',
                read: {
                    statutes: 'Read the statutes',
                    internal_rules: 'Read the internal rules',
                },
            },
            page: {
                index: 'Contents',
                versions: 'Versions',
                inForceSince: 'In force, approved on {date}',
                repealedOn: 'Repealed on {date}.',
                proposalNotice: 'Proposal for the assembly of {date}: not in force yet.',
                copyLink: 'Copy link to «{article}»',
                copied: 'Link copied',
                copyFailed: 'The link could not be copied',
                empty: {
                    statutes: 'No statutes have been published yet.',
                    internal_rules: 'No internal rules have been published yet.',
                },
            },
        },
        membersOnly: {
            title: 'This section is for members only',
            body: 'The transparency portal is reserved for the members of the association.',
            home: 'Back to the home page',
        },
    },
};
