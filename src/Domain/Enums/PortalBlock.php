<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Enums;

/**
 * The parts of `/transparencia` with an audience of their own in the settings, in the page's order.
 * Which audiences each one admits is decided here: what usually holds names, signatures or identity
 * numbers is never public, and the association's rules are never hidden. Hiding is presentation
 * only, so published documents still open from their address; hidden requests are also refused by
 * the server.
 */
enum PortalBlock: string
{
    case Introduction = 'introduction';

    case Statutes = 'statutes';

    case InternalRules = 'internal_rules';

    case Assembly = 'assembly';

    case HeldAssemblies = 'held_assemblies';

    case Association = 'association';

    case Board = 'board';

    case MemberCount = 'member_count';

    case Fees = 'fees';

    case Grants = 'grants';

    case Documents = 'documents';

    case Requests = 'requests';

    /** Key both figures shared while they were one block («Socios en cifras») */
    private const string FORMER_FIGURES_KEY = 'show_figures';

    public static function ofRules(RuleKind $kind): self
    {
        return match ($kind) {
            RuleKind::Statutes => self::Statutes,
            RuleKind::InternalRules => self::InternalRules,
        };
    }

    /** Key of its audience in the module's settings */
    public function settingKey(): string
    {
        return 'show_'.$this->value;
    }

    public function label(): string
    {
        return __('transparency::messages.settings.blocks.'.$this->value);
    }

    public function admits(PortalAudience $audience): bool
    {
        return match ($audience) {
            PortalAudience::Members => true,
            PortalAudience::Hidden => ! in_array($this, [self::Statutes, self::InternalRules], true),
            PortalAudience::Public => ! in_array($this, [self::Assembly, self::HeldAssemblies, self::Documents, self::Requests], true),
        };
    }

    /**
     * Who it is for according to some settings, saved or from the form. An audience it does not
     * admit counts as members only, like a setting that is missing or cannot be read.
     *
     * @param  array<array-key, mixed>  $settings
     */
    public function audienceIn(array $settings): PortalAudience
    {
        $audience = PortalAudience::fromSetting($settings[$this->settingKey()] ?? $settings[$this->formerKey()] ?? null);

        return $this->admits($audience) ? $audience : PortalAudience::Members;
    }

    private function formerKey(): string
    {
        return match ($this) {
            self::MemberCount, self::Fees => self::FORMER_FIGURES_KEY,
            default => $this->settingKey(),
        };
    }
}
