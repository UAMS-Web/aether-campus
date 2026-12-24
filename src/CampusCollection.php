<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Campus;

/**
 * The handle of the collection this add-on serves, in one place.
 *
 * The collection holds buildings, parking and every other point of interest, so
 * its handle is `points_of_interest`. It was `facilities` before; for one
 * release the old handle keeps working beside the new one (`legacy_handle_fallback`
 * in `config/aether-campus.php`), so a host that has not renamed its collection
 * yet still boots and still resolves every computed value.
 */
final class CampusCollection
{
    /**
     * The collection handle.
     */
    public const string HANDLE = 'points_of_interest';

    /**
     * The handle the collection had before the rename, honored while the fallback is on.
     */
    public const string LEGACY_HANDLE = 'facilities';

    /**
     * Every handle the add-on serves: the collection's own, plus the old one while the fallback is on.
     *
     * @return list<string>
     */
    public static function handles(): array
    {
        // Honor the old handle only while the fallback option is on
        if (config('aether-campus.legacy_handle_fallback') === true) {
            return [self::HANDLE, self::LEGACY_HANDLE];
        }

        return [self::HANDLE];
    }
}
