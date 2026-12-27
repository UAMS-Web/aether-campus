<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Campus;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Event;
use Statamic\Events\EntryDeleted;
use Statamic\Events\EntrySaved;
use Statamic\Facades\Blueprint;
use Statamic\Providers\AddonServiceProvider;
use Statamic\Tags\Tags;
use UAMSWeb\Aether\Campus\Computeds\Registration\FacilitiesEntranceComputedsRegistrar;
use UAMSWeb\Aether\Campus\Computeds\Registration\FacilitiesInheritedAddressComputedsRegistrar;
use UAMSWeb\Aether\Campus\Computeds\Registration\FacilitiesInheritedParkingComputedsRegistrar;
use UAMSWeb\Aether\Campus\Computeds\Registration\FacilitiesPedestrianExitComputedsRegistrar;
use UAMSWeb\Aether\Campus\Computeds\Registration\FacilitiesPointOfInterestComputedsRegistrar;
use UAMSWeb\Aether\Campus\Computeds\Registration\FacilitiesReverseReferenceComputedsRegistrar;
use UAMSWeb\Aether\Campus\Computeds\Reverse\ReverseEntryReferenceResolver;
use UAMSWeb\Aether\Campus\Contracts\ResolvesFacilityAddress;
use UAMSWeb\Aether\Campus\Contracts\ResolvesFacilityParking;
use UAMSWeb\Aether\Campus\Services\FacilityInheritedAddressService;
use UAMSWeb\Aether\Campus\Services\FacilityInheritedParkingService;
use UAMSWeb\Aether\Campus\Tags\CampusTags;
use UAMSWeb\Aether\Campus\Taxonomies\PointOfInterestCategoryTaxonomy;

/**
 * Service provider for the add-on.
 *
 * The host application discovers it through `extra.laravel.providers` in
 * `composer.json`. Register the add-on's tags, fieldtypes, listeners, routes and
 * the like here, using the properties `AddonServiceProvider` documents, or in
 * `bootAddon()` for anything that needs Statamic booted first.
 */
class ServiceProvider extends AddonServiceProvider
{
    /**
     * The Vite build of the Control Panel assets. `input` and `publicDirectory`
     * must match `vite.config.js`; the built files are committed under
     * `resources/dist`.
     *
     * It is set in the constructor rather than as a property default: the coverage
     * driver attributes no line to a property default, so Pest reports each item's
     * mutant as uncovered and no test can kill it.
     *
     * @var array{input: list<string>, publicDirectory: string}
     */
    protected $vite;

    /**
     * The Antlers tags the add-on registers, set in the constructor for the reason `$vite` is.
     *
     * @var list<class-string<Tags>>
     */
    protected $tags;

    /**
     * Set the Vite build of the Control Panel assets.
     *
     * @param  Application  $app  The application the provider belongs to.
     */
    public function __construct($app)
    {
        parent::__construct($app);

        // Register the `campus` tag
        $this->tags = [CampusTags::class];

        // Point Vite at the Control Panel entries and their committed build directory
        $this->vite = [
            'input' => [
                'resources/js/cp.js',
                'resources/css/cp.css',
            ],
            'publicDirectory' => 'resources/dist',
        ];
    }

    /**
     * The directory holding a collection's blueprints, read in place of the host's
     * `resources/blueprints/collections/<collection>/`.
     *
     * Listing them needs the `statamic/cms` patch `statamic-blueprint-namespace-slash` in the host:
     * unpatched, a collection listing its blueprints from an added namespace fails with
     * "Undefined array key 0".
     *
     * @param  string  $collection  The collection handle.
     */
    public static function collectionBlueprintPath(string $collection): string
    {
        return \dirname(__DIR__)."/resources/collection-blueprints/{$collection}";
    }

    /**
     * Bind the published interfaces to their implementations.
     */
    public function register(): void
    {
        // Statamic's add-on provider defines no `register()` (statamic/cms 6.40.0, revision 34dd84d), so this reaches
        // the empty Illuminate method and the call has no effect to observe; it stays so a later parent hook still runs.
        // @pest-mutate-ignore: RemoveMethodCall
        parent::register();

        $this->app->bind(ResolvesFacilityAddress::class, FacilityInheritedAddressService::class);
        $this->app->bind(ResolvesFacilityParking::class, FacilityInheritedParkingService::class);
    }

    /**
     * Boot the add-on once Statamic has booted: register the computed values on `points_of_interest`.
     */
    public function bootAddon(): void
    {
        // Serve the blueprints as the collection's own, with their handles unchanged, under every handle the add-on serves
        foreach (CampusCollection::handles() as $collection) {
            Blueprint::addNamespace("collections.{$collection}", self::collectionBlueprintPath(CampusCollection::HANDLE));
        }

        // Serve the points-of-interest category term blueprints and make sure the taxonomy exists
        Blueprint::addNamespace('taxonomies.'.PointOfInterestCategoryTaxonomy::HANDLE, PointOfInterestCategoryTaxonomy::blueprintPath());
        $this->app->make(PointOfInterestCategoryTaxonomy::class)->ensureExists();

        $this->app->make(FacilitiesInheritedAddressComputedsRegistrar::class)->register();
        $this->app->make(FacilitiesInheritedParkingComputedsRegistrar::class)->register();
        $this->app->make(FacilitiesReverseReferenceComputedsRegistrar::class)->register();
        $this->app->make(FacilitiesPointOfInterestComputedsRegistrar::class)->register();
        $this->app->make(FacilitiesEntranceComputedsRegistrar::class)->register();
        $this->app->make(FacilitiesPedestrianExitComputedsRegistrar::class)->register();

        // A saved or deleted entry can change what references what, so drop the reverse indexes of this request
        Event::listen([EntrySaved::class, EntryDeleted::class], static function (): void {
            ReverseEntryReferenceResolver::forget();
        });
    }
}
