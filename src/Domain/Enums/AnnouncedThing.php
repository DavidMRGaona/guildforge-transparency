<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Enums;

/**
 * What members are told of, once each, when it is published. A version of the rules is told twice:
 * as a proposal for the assembly and when it comes into force.
 */
enum AnnouncedThing: string
{
    case Document = 'document';
    case RuleProposal = 'rule_proposal';
    case RuleInForce = 'rule_in_force';
}
