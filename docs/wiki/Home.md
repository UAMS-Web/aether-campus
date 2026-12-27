Aether Campus keeps the places a UAMS site talks about: facilities, buildings and their parking. It adds the `points_of_interest` collection's blueprints to a Statamic site, works out each facility's effective address and parking from the structure around it, and offers two interfaces so other add-ons can read those answers without knowing how they are found. It is written for site builders who author facilities and for developers who read them from another add-on.

This wiki holds the documentation: a walkthrough, guides by task, the reference and troubleshooting. The [README](https://github.com/UAMS-Web/aether-campus#readme) keeps the overview, the requirements and installation.

## Getting started

- [Installation (README)](https://github.com/UAMS-Web/aether-campus#installation): add the package to a Statamic install.
- [Walkthrough](Walkthrough.md): enter a building and a wing, and see the wing take its building's address.

## Guides

- [Giving a building parking](Giving-a-building-parking.md): link a building to a parking facility, and override what a wing inherits.
- [Reading facility values from another add-on](Reading-facility-values-from-another-add-on.md): resolve an address or parking through the published interfaces.

## Troubleshooting

- [Troubleshooting](Troubleshooting.md): one entry per symptom, with its cause and fix.

## Reference

- [Computed values](Computed-values.md): every value the add-on computes on a facility, and the `campus:entrances` tag.
- [Blueprints](Blueprints.md): the facility blueprints, the entrances and pedestrian exits grids and the fields that drive inheritance.
- [Interfaces](Interfaces.md): the two interfaces other add-ons read.
- [Configuration](Configuration.md): the one setting, which keeps the old `facilities` handle working.

## Project

- [Project](Project.md): where the add-on is developed and how to report a problem.
