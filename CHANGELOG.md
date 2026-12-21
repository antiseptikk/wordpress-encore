# Changelog

## Unreleased (2.0.0)

See "Upgrading from 1.x" in the README.

### Changed

- **Breaking:** PHP 8.2 or newer is required.
- **Breaking:** `register()`, `enqueue()` and `getAssets()` no longer take a name as first argument, and the config
  argument is optional.
- **Breaking:** the entry point file is registered under the stable handle `encore_<entry point>`; `getHandle()` takes
  the entry point name only.
- **Breaking:** `getEntrypoint()` no longer takes an argument.
- The missing entry point error names the requested entry point and lists the available ones.

### Added

- Handle prefix configurable with a fifth constructor argument.
- "Options", "Handles" and "Upgrading from 1.x" sections in the README.

### Removed

- **Breaking:** `getManifest()`.

### Fixed

- Any absolute or protocol-relative asset URL is left untouched, not only the ones containing `localhost`.
- The PHP version constraint matched every PHP version.
- Double slash in the `entrypoints.json` path.

## 1.1.1 - 2023-09-07

### Fixed

- Argument order of `strpos()` in `getUrl()`.
