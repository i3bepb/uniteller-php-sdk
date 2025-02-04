# Contributing to the Uniteller PHP SDK

This guide covers the [i3bepb/uniteller-php-sdk](https://github.com/i3bepb/uniteller-php-sdk) fork. The redesigned SDK is on `dev`. The `master` branch contains the earlier implementation.

Please follow the [Code of Conduct](CODE_OF_CONDUCT.md) in discussions and reviews.

## Set up a working copy

Install Composer, PHP and the extensions listed in [composer.json](composer.json). Clone the development branch, create a branch for your change and install the development dependencies.

```sh
git clone --branch dev https://github.com/i3bepb/uniteller-php-sdk.git
cd uniteller-php-sdk
git checkout -b fix/order-status
composer install
```

Replace `fix/order-status` with a name that describes your change. If you already have a checkout, create your branch from an up-to-date `dev`.

## Make and test a change

- Follow the style of the surrounding code and keep the SDK compatible with the PHP versions declared in [composer.json](composer.json).
- For a bug fix, add a regression test that fails before the fix. For new behavior, test the expected result and relevant error cases.
- Use synthetic data and mocked HTTP responses in tests. Keep shop credentials, customer details and raw signature logs out of commits, pull requests and screenshots.
- When public behavior changes, update the [English](README.md) and [Russian](README_RU.md) documentation. Describe any migration steps in [UPGRADING.md](UPGRADING.md).

Run the test suite from the repository root.

```sh
php vendor/bin/phpunit --do-not-cache-result
```

The redirect test `testGoSendsHeader` uses Xdebug to inspect the HTTP headers. Without Xdebug, run the remaining tests with this command.

```sh
php vendor/bin/phpunit --do-not-cache-result --filter '^(?!.*testGoSendsHeader)'
```

## Submit a pull request

If you cloned the repository as shown above, `origin` points to the SDK repository. To contribute from your own GitHub fork, add it as a separate remote. Replace `YOUR_USERNAME` with your GitHub login.

```sh
git remote add fork https://github.com/YOUR_USERNAME/uniteller-php-sdk.git
git push -u fork HEAD
```

Open a pull request against the `dev` branch of `i3bepb/uniteller-php-sdk`. Keep it focused on one change. Describe the problem, the expected behavior and how you tested it. Mention any tests you skipped.
