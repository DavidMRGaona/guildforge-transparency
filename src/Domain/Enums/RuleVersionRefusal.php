<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Enums;

/**
 * Why a change to a version of the rules is refused.
 */
enum RuleVersionRefusal: string
{
    /** Its text changes only while it is a draft or a proposal */
    case TextLocked = 'text_locked';

    /** Not possible from the status it has now */
    case WrongStatus = 'wrong_status';

    /** A proposal says which assembly it is for */
    case AssemblyDateMissing = 'assembly_date_missing';

    /** Another version of the same kind is already proposed */
    case AnotherProposal = 'another_proposal';

    case ApprovalDateMissing = 'approval_date_missing';

    case ApprovalInTheFuture = 'approval_in_the_future';

    /** The version in force was approved later: this one would repeal a newer text */
    case OlderThanTheVersionInForce = 'older_than_the_version_in_force';

    /** A repealed version approved after the one in force */
    case ApprovalAfterTheVersionInForce = 'approval_after_the_version_in_force';

    /** A repealed version repealed after the one in force was approved */
    case RepealAfterTheVersionInForce = 'repeal_after_the_version_in_force';

    /** The version in force approved before a repealed one */
    case ApprovalBeforeARepealedVersion = 'approval_before_a_repealed_version';

    /** Nothing to see in it */
    case NameMissing = 'name_missing';

    /** Another version of the same kind has that name */
    case NameTaken = 'name_taken';

    /** Only the statutes are inscribed in the register */
    case RegistrationNotApplicable = 'registration_not_applicable';

    case RegistrationBeforeApproval = 'registration_before_approval';

    case RegistrationInTheFuture = 'registration_in_the_future';

    case RepealDateMissing = 'repeal_date_missing';

    case RepealBeforeApproval = 'repeal_before_approval';

    case RepealInTheFuture = 'repeal_in_the_future';

    /** Only drafts and proposals are deleted: what was in force is the association's history */
    case NotDeletable = 'not_deletable';

    /** A proposal is not approved yet: there is no certified copy of it */
    case CopyNotForProposals = 'copy_not_for_proposals';

    public function message(): string
    {
        return (string) __('transparency::messages.rules.version_refusals.'.$this->value);
    }
}
