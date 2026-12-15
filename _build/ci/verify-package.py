#!/usr/bin/env python3
"""Verify a built Jevix transport package (used by CI build-smoke and release).

Checks the zip produced by _build/build.transport.php:
- manifest exists and contains an xPDOObjectVehicle marker;
- runtime vendor is present (vendor/autoload.php + Jevix core sources),
  i.e. the build-time composer install (#7) actually ran;
- no test/dev files leaked into the package (staging strip, #13).

Usage: verify-package.py <path-to-transport.zip>
"""

import sys
import zipfile


def main() -> int:
    if len(sys.argv) != 2:
        print("usage: verify-package.py <transport.zip>", file=sys.stderr)
        return 2
    zpath = sys.argv[1]

    with zipfile.ZipFile(zpath) as zf:
        names = zf.namelist()
        manifests = [
            n for n in names
            if n.endswith("manifest.php") or n.endswith("/manifest") or n == "manifest"
        ]
        if not manifests:
            print("ERROR: no manifest in transport zip", file=sys.stderr)
            return 1
        for name in manifests:
            if b"xPDOObjectVehicle" not in zf.read(name):
                print(f"ERROR: no xPDOObjectVehicle marker in {name}", file=sys.stderr)
                return 1
            print(f"OK: {name} contains an xPDOObjectVehicle marker")

        if not any(
            "/jevix/vendor/autoload.php" in n or n.endswith("/jevix/vendor/autoload.php")
            for n in names
        ):
            print(
                "ERROR: vendor/autoload.php missing from package "
                "(composer install at build time broken?)",
                file=sys.stderr,
            )
            return 1
        if not any("/vendor/modx-pro/jevix/src/Jevix.php" in n for n in names):
            print("ERROR: Jevix core missing from package", file=sys.stderr)
            return 1

        if not any(n.endswith('/jevix/docs/changelog.txt') for n in names):
            print("ERROR: docs/changelog.txt missing from package", file=sys.stderr)
            return 1

        leaks = [
            n for n in names
            if "/jevix/tests/" in n
            or "/jevix/vendor/modx-pro/jevix/tests/" in n
            or n.endswith("phpunit.xml.dist")
        ]
        if leaks:
            print("ERROR: test/dev files leaked into transport package:", file=sys.stderr)
            print("\n".join(leaks[:20]), file=sys.stderr)
            return 1

        print("OK: vendor present, Jevix core present, no tests/ leak")
        print("package ready:", zpath)

    return 0


if __name__ == "__main__":
    sys.exit(main())
