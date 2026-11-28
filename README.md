# Aether Campus

Facilities, buildings and parking for UAMS Statamic sites, with address and parking resolvers. The add-on is part of the Aether ecosystem and lives under the `UAMSWeb\Aether\Campus` namespace.

This repository is the skeleton: it boots as a Statamic add-on and holds no feature code yet. The code moves in from the host site in later tickets.

## Requirements

- PHP 8.4 or later
- Statamic 6.35 or later

## Installation

Check the [requirements](#requirements) first, then:

```bash
composer require uams-web/aether-campus
```

The service provider is discovered through `extra.laravel.providers`. To publish the configuration file:

```bash
php artisan vendor:publish --tag=aether-campus-config
```

## License

MIT. See [`LICENSE`](LICENSE).

## Development

Developing against a host application is covered in [the development guide](docs/DEVELOPMENT.md), and the Packagist and Marketplace steps in [the submission checklist](docs/SUBMISSION.md). The gate is `composer ci`; `AGENTS.md` lists the commands.

Decisions are recorded in [`docs/DECISIONS.md`](docs/DECISIONS.md).
