# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project
adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- Add typed headless WordPress REST endpoints: declared parameters, fixed output shape, signed cursor pages, ETag and TTL cache, and `Kit::register()`.
- Initial project structure from the factory utility template.

### Fixed

- Refuse integer strings such as `-0` and `007`, and names, namespaces, routes and cursors that end with a newline.
