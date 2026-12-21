<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Support;

use App\Application\Profiles\DTOs\ProfileCardDTO;
use App\Application\Profiles\Services\ProfileCardServiceInterface;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * A card service that gives a card only for the accounts it was told about, and remembers who
 * was asking.
 */
final class FakeProfileCards implements ProfileCardServiceInterface
{
    /** @var list<array{userId: string, viewerId: string|int|null}> */
    public array $asked = [];

    /**
     * @param  array<string, string>  $urls  account id => profile url
     */
    public function __construct(private readonly array $urls = []) {}

    public function card(string $userId, ?Authenticatable $viewer): ?ProfileCardDTO
    {
        $this->asked[] = ['userId' => $userId, 'viewerId' => $viewer?->getAuthIdentifier()];

        if (! isset($this->urls[$userId])) {
            return null;
        }

        return new ProfileCardDTO(
            handle: 'perfil',
            publicName: 'Nombre del perfil',
            url: $this->urls[$userId],
            avatarUrl: null,
            bannerUrl: null,
            memberSince: null,
            showsMembership: false,
            isOwner: false,
            stats: [],
        );
    }
}
