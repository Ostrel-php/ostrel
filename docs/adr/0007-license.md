# ADR 0007: License: MPL-2.0

- **Status:** Accepted
- **Date:** 2026-12-08

## Context

Ostrel is a framework: its adoption depends on applications being free to use it under any license, including proprietary ones. At the same time, improvements made to Ostrel itself should come back to the project instead of remaining private.

Options considered:

| License | Applications using Ostrel can be proprietary | Modifications to Ostrel must be shared |
|---|---|---|
| MIT, Apache-2.0 | Yes | No |
| MPL-2.0 | Yes | Yes, per file |
| LGPL-3.0 | Yes, in principle | Yes, but "linking" is ambiguous for interpreted PHP code |
| GPL-3.0, AGPL-3.0 | No | Yes |

## Decision

Ostrel is released under the [Mozilla Public License 2.0][mpl] (SPDX[^spdx] identifier `MPL-2.0`).

- The full license text is in the repository `LICENSE` file.
- `composer.json` declares `"license": "MPL-2.0"`.
- Every PHP source file of Ostrel starts with the Exhibit A notice:

  ```php
  /*
   * This Source Code Form is subject to the terms of the Mozilla Public
   * License, v. 2.0. If a copy of the MPL was not distributed with this
   * file, You can obtain one at https://mozilla.org/MPL/2.0/.
   */
  ```

  The coding standard tooling enforces this header.

## Consequences

- Application code (controllers, DTOs, services) written with Ostrel is not affected by the license.
- Modified Ostrel files distributed by third parties must be published under MPL-2.0.
- MPL-2.0 is compatible with the MIT-licensed dependencies (Symfony, Symfony polyfills, Doctrine).
- The license does not protect the "Ostrel" name; that is a trademark matter.

[^spdx]: SPDX is a standard list of short license identifiers used by package managers, including Composer.

[mpl]: https://www.mozilla.org/en-US/MPL/2.0/
