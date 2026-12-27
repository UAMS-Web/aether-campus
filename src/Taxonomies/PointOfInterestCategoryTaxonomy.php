<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Campus\Taxonomies;

use Illuminate\Support\Facades\Log;
use Statamic\Facades\Taxonomy;
use Statamic\Stache\Stache;
use Statamic\Stache\Stores\TaxonomiesStore;
use Statamic\Taxonomies\Taxonomy as StatamicTaxonomy;

/**
 * Makes sure the points-of-interest category taxonomy exists, so a host needs no
 * content file of its own for it.
 */
final class PointOfInterestCategoryTaxonomy
{
    /**
     * The taxonomy handle, which stays stable because entries store terms against it.
     */
    public const string HANDLE = 'point_of_interest_categories';

    /**
     * The directory holding the taxonomy's term blueprints, served under `taxonomies.point_of_interest_categories`.
     */
    public static function blueprintPath(): string
    {
        return \dirname(__DIR__, 2).'/resources/taxonomy-blueprints/'.self::HANDLE;
    }

    /**
     * Create the taxonomy when the host has none under the handle.
     *
     * A host that already has a taxonomy file under the handle keeps it untouched. Nothing
     * is written when the host's taxonomy directory is not writable, so a read-only
     * deployment boots and logs a warning; the host then creates the file itself.
     */
    public function ensureExists(): void
    {
        // Leave an existing taxonomy alone
        if (Taxonomy::handleExists(self::HANDLE)) {
            return;
        }

        // Skip the write on a deployment whose content directory is read-only
        /** @var TaxonomiesStore $store */
        $store = app(Stache::class)->store('taxonomies');
        $directory = $store->directory();
        if (! is_dir($directory) || ! is_writable($directory)) {
            // Say so, because nothing else shows that the category field has no taxonomy behind it (#178)
            Log::warning(
                'The point of interest categories taxonomy was not created: the taxonomies directory is missing or not writable. Create the directory or make it writable, or add the taxonomy file to the deployment.',
                ['taxonomy' => self::HANDLE, 'directory' => $directory]
            );

            return;
        }

        // Create the taxonomy with its handle and title
        /** @var StatamicTaxonomy $taxonomy */
        $taxonomy = Taxonomy::make(self::HANDLE);
        $taxonomy->title('Point of Interest Categories');
        $taxonomy->save();
    }
}
