# internal/toml

This folder holds the `src` folder of the internal/toml library.

- Source: https://github.com/php-internal/toml (Packagist: internal/toml)
- Author: Aleksei Gagarin (roxblnfk)
- Licence: BSD 3-Clause, see LICENSE.md in this folder
- Copied from commit a8cad18 (2026-10-22, after release 1.1.3)

## Changes made here (toml package 1.0.1)

Both are in `src/Encoder`, the parser is unchanged.

- `ArrayToDocumentConverter.php`: keys that contain a dot, such as `"lobby.example.com"`, were written without quotes,
  so they were read back as nested tables. Key paths are now kept as lists of segments, so each key is quoted when it needs to be.
- `ValueFactory.php`: floats were written with PHP's `(string)` cast, so `30.0` was written as `30` (read back as an integer)
  and some values lost precision. They are now written with `var_export`, plus `.0` for whole numbers.
