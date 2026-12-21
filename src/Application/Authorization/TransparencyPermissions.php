<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\Authorization;

/**
 * The module's permissions, as the core stores them (`<module>:<name>`). None is suggested for any
 * role: an administrator gives it to the roles of the board in the role editor. Reading the portal
 * is not a permission: it is being a member of the association, asked on every request.
 */
final class TransparencyPermissions
{
    /** Manage everything of the portal from the panel: its documents (drafts included), the board of directors and its settings */
    public const string MANAGE = 'transparency:transparency.manage';
}
