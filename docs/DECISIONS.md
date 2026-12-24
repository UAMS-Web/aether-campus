# Decision log

The canonical record of **why** this repository is the way it is: the reasoning and the **rejected alternatives** behind decisions that have closed. It is the guard against silently reopening a settled decision.

**Consult it before acting.** Before proposing a change, reopening a question, or picking an approach, check here first: the path under consideration may already be a decided-and-recorded one, or an explicitly rejected one. If it is, follow the record (or make the case to revisit it); do not quietly re-decide.

**When a seam closes, record the verdict in both places.** Capture the *what*, *why* and rejected alternatives **here** (the cross-ticket index) **and** in the GitHub issue's `## Decision` section (the per-ticket record), keeping the two in sync. This file does not replace the issue tracker, which stays the system of record for a single ticket's status.

See the [`design-decision-forks`](../.claude/rules/design-decision-forks.md) rule for how a fork is surfaced and driven to resolution before its verdict lands here.

## How to add an entry

Oldest first, one entry per closed decision, so **a new entry is appended to the end of the file**. Keep it terse; the issue carries the depth. Each entry is preceded by exactly one blank line, which `scripts/check-decision-log-order.mjs` enforces along with the date order. The file is marked `merge=union` in `.gitattributes`, so two branches that each append an entry merge without a conflict.

```markdown
## YYYY-MM-DD: <short decision title> (<#issue or area>)

**Decision.** <what was decided, in a sentence or two>

**Why.** <the reasoning that settled it>

**Rejected.** <the alternatives considered, and why each lost>

**Companion.** <link to the GitHub issue holding the full reasoning>
```

---

## 2026-11-28: Facilities, buildings and parking are their own add-on (UAMS-Web/aether-campus#1)

**Decision.** `uams-web/aether-campus` holds facilities, buildings and parking, with address and parking resolvers, under the namespace `UAMSWeb\Aether\Campus`. It started from `UAMS-Web/statamic-addon-template` and carries no synced files (`.agents/`, `.claude/`, `.cursor/` arrive through the sync) and is MIT licensed: a `LICENSE` file and `"license": "MIT"` in `composer.json`.

**Why.** Places and their addresses and parking are a content domain that the sites share and that changes on its own schedule, so it is released and versioned apart from the host. The decision to extract it is recorded on `UAMS-Web/uams-statamic#1606` and `UAMS-Web/uams-statamic#1608`. The MIT license matches the other add-ons and goes ahead of UAMS legal's general decision in `UAMS-Web/uams-statamic#261`, on Josh's ruling of 2026-11-28.

**Rejected.** Leaving the code in the host: every site would keep a copy of the same domain logic. Folding it into another Aether add-on: it would tie this domain's releases to an unrelated one. Waiting for legal's general decision before declaring any license: the sibling add-ons already ship MIT.

**Companion.** `UAMS-Web/uams-statamic#1606`, `UAMS-Web/uams-statamic#1608` and `UAMS-Web/uams-statamic#261`.

---

## 2026-11-29: Facilities and parking move in with two published interfaces (UAMS-Web/aether-campus#5)

**Decision.** The `facilities` blueprints are served from `resources/collection-blueprints/facilities` under the `collections.facilities` namespace, as `aether-clinical` does. The address and parking resolvers are published as `ResolvesFacilityAddress` and `ResolvesFacilityParking` and bound in the container, so a clinical location reads a facility through them and the add-on reads `clinical_locations` by handle only. The computeds register on `facilities` only. Two host helpers are copied in unchanged apart from their namespace: `ContentAncestorIds::forEntry` as `Support\AncestorIds`, and `ReverseEntryReferenceResolver`.

**Why.** Handles stay unchanged so stored content keeps resolving. Interfaces keep the dependency one-way: the clinical add-on requires this one, not the reverse.

**Rejected.** Namespaced-only blueprints (`aether-campus::<handle>`): the host's collection would not resolve them. Registering the `clinical_locations` computeds here: they move with the clinical add-on.

**Companion.** `UAMS-Web/uams-statamic#1606`, `UAMS-Web/uams-statamic#1607` and `UAMS-Web/aether-clinical#7`. The copied resolver is temporary until a shared home exists.

---

## 2026-12-14: The `statamic/cms` floor is `^6.43.2` (UAMS-Web/aether-campus#103)

**Decision.** `composer.json` requires `statamic/cms` `^6.43.2`, as every UAMS-Web repository does.

**Why.** `uams-web/patches-statamic-cms` pins an exact 6.43 release and the version in use is on that line or later, so the older releases the constraint allowed were not tested.

---

## 2026-12-14: Guard scripts run from the synced skill copies (UAMS-Web/aether-campus#98)

**Decision.** `composer`, the pre-commit hook and `ci.yml` run the guards under `.claude/skills/`. Three scripts stay in `scripts/`: `setup-git-hooks.php` and `spell.mjs`, which are templates their skills say to copy into the repository, and `check-parallel-safe-tests.php`, which no skill ships.

**Why.** The local copies had drifted from the ones CI runs, so the two gates could disagree.

---

## 2026-12-20: Facility and parking addresses use the `address` fieldtype (UAMS-Web/aether-campus#124)

**Decision.** The `facilities` blueprints hold one `address` field in place of `streetaddress`, `city`, `state` and `zip`, and the resolver reads only that field. A parking area shows its street line only. The host converts existing entries.

**Why.** Clinic locations already store addresses this way, and the switch is made before the next pilot import.

**Rejected.** Keeping the four flat fields; reading both shapes, which would keep two stored forms alive; giving a parking area a full address, which would change what it inherits.

**Companion.** UAMS-Web/aether-campus#124

---

## 2026-12-24: Points of interest live in `facilities` with a taxonomy the add-on creates (UAMS-Web/aether-campus#136)

**Decision.** `point_of_interest` is a sixth blueprint in the `facilities` collection, with the handle unchanged and no new collection. Its categories are terms of the `point_of_interest_categories` taxonomy, whose term blueprint is served under `taxonomies.point_of_interest_categories`. The add-on creates the taxonomy at boot when the host has none and the taxonomy directory is writable. The coordinate of a place is its own `map` point, otherwise its building's `map` (the main entrance), computed as `resolved_coordinate`.

**Why.** The wayfinding add-on reads one content model, and a host should need nothing beyond requiring the add-on. Statamic keeps taxonomies as host content files with no runtime registration, so creating the file is the only way to meet that.

**Rejected.** A separate collection: the ticket keeps the handle and defers any rename. Requiring the host to add the taxonomy file: a host edit beyond requiring the add-on. Writing the file regardless of permissions: a read-only deployment would fail to boot, so a directory that is not writable is skipped and the host adds the file.

**Companion.** UAMS-Web/aether-campus#136

---

## 2026-12-24: Building entrances are a grid on the `building` blueprint (UAMS-Web/aether-campus#137)

**Decision.** A building stores its entrances in an `entrances` grid: name, point, main flag, step-free access, automatic door, how the door opens, hours note and arrival description. `step_free` and `automatic_door` store `yes`, `no` or `unknown`, and anything missing or unrecognized reads as `unknown`. The list is computed on read as `resolved_entrances`, ordered step-free first, then unknown, then not step-free, main entrances ahead within each group. The main entrance point, `resolved_main_entrance_coordinate`, is the first main entrance with a point, otherwise the building's `map`, and `point_of_interest` coordinates fall back to it. The `campus:entrances` tag returns the list for a building by entry id.

**Why.** The ticket's acceptance criteria put the fields on the building's own blueprint, and a grid keeps an entrance with its building, adds no blueprint and leaves every existing handle unchanged.

**Rejected.** Entrances as entries linked to a building: a seventh blueprint and a second lookup for every route, and an entrance could outlive its building. A boolean for step-free access: it cannot say "not checked", and an unchecked entrance would read as inaccessible or, worse, accessible. A tag filter that treats an unrecognized value as no filter: a typo would list every entrance as step-free.

**Companion.** UAMS-Web/aether-campus#137

---

## 2026-12-24: Pedestrian exits are a grid on the parking blueprints (UAMS-Web/aether-campus#145)

**Decision.** A parking facility and a parking area store where people leave on foot in a `pedestrian_exits` grid: name, point, step-free access and automatic door, with the same `yes`, `no` or `unknown` values and `unknown` default as a building's entrances. The list is computed on read as `resolved_pedestrian_exits`, ordered step-free first, then unknown, then not step-free, with the stored order kept in a group, and is `null` on every other blueprint. The entry's own `map` keeps its meaning, where vehicles enter, and its instructions say so.

**Why.** A walking route that starts at a parking structure needs the pedestrian exit, which is not the vehicle entrance the single `map` point records. The grid mirrors the building entrances grid (#137), so a consumer reads both the same way, and it adds no blueprint and leaves every existing handle unchanged.

**Rejected.** Reusing the building `entrances` service for parking: it is tied to the `building` blueprint, its main-entrance flag and fallback to the building point have no parking meaning, and widening it would have touched code already pinned by mutation tests. Pedestrian exits as entries linked to the parking entry: a seventh blueprint and a second lookup, and an exit could outlive its parking entry. Changing the meaning of `map`: stored points would silently move from vehicle entrance to pedestrian exit.

**Companion.** UAMS-Web/aether-campus#145

---

## 2026-12-24: The collection handle is `points_of_interest`, with the old handle kept for one release (UAMS-Web/aether-campus#138)

**Decision.** The collection the add-on serves is `points_of_interest`, in one place (`UAMSWeb\Aether\Campus\CampusCollection`). The blueprints live in `resources/collection-blueprints/points_of_interest` under the `collections.points_of_interest` namespace, every computed value is registered on that collection, and the `entries` fields in the add-on's blueprints list it. Blueprint handles, field handles, computed handles and class names do not change.

**Why.** The collection holds points of interest of every kind beside buildings and parking (#136), and its handle should say so. Doing it while few hosts hold content under the old handle costs less than later.

**Fallback.** `legacy_handle_fallback` in `config/aether-campus.php`, on by default, also serves the blueprints under `collections.facilities` and registers every computed value on `facilities`, so a host that has not renamed its collection still boots and resolves every value. It cannot change the collections an `entries` field lists, so the add-on's own pickers need the renamed collection. The option is removed in the release after the one that ships it.

**Rejected.** Listing both handles in each `entries` field: Statamic reads a listed collection that does not exist as a null and fails on it, so a host holding only one of them would break. A runtime rewrite of the blueprints to follow the host's handle: more moving parts than a one-release bridge warrants. Renaming the `Facilities*` classes with the handle: they are internal to this add-on's wiring and the ticket moves the handle only.

**Companion.** UAMS-Web/aether-campus#138. Consumers of the old handle outside this add-on are tracked in their own repositories.
