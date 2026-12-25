"""Tes perilaku pemetaan tujuan deploy, dijalankan lewat PHP CLI.

Memuat `deploy-lib.php` — sumber yang sama yang dipakai handler produksi —
sehingga tes mengunci perilaku nyata, bukan salinan logika.

Kesalahan tata letak paling mahal: `public/*` mendarat di tempat yang tidak
dilayani web. Pengukuran 2026-11-20 menunjukkan `api/public/` adalah docroot
Laravel efektif (request `/api/...` di-rewrite ke `api/public/index.php`).
"""

import json
import shutil
import subprocess
import unittest
from pathlib import Path

LIB = Path(__file__).resolve().parents[2] / "backend" / "deploy-cpanel" / "deploy-lib.php"

HARNESS = r"""require $argv[1];

$cases = json_decode($argv[2], true);
$out = [];
foreach ($cases as $case) {
    $result = resolve_destination($case, '/srv/api/public', '/srv/api');
    $out[$case] = [
        'allowed' => $result !== null,
        'base' => $result === null ? null : ($result[0] === '/srv/api/public' ? 'public' : 'app-root'),
        'relative' => $result === null ? null : $result[1],
    ];
}
echo json_encode($out);
"""


@unittest.skipIf(shutil.which("php") is None, "PHP CLI tidak tersedia")
class DestinationMappingTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cases = [
            "public/index.php",
            "public/.htaccess",
            "public/build/manifest.json",
            "artisan",
            "app/Models/User.php",
            "vendor/autoload.php",
            "routes/web.php",
            ".env",
            "storage/logs/laravel.log",
            "bootstrap/cache/config.php",
            "php.ini",
            ".user.ini",
            ".htaccess",
            "public/cpanel-deploy.php",
            "../escape.php",
            "app/../../escape.php",
            "/absolute.php",
            "public",
        ]

        result = subprocess.run(
            ["php", "-r", HARNESS, LIB.as_posix(), json.dumps(cases)],
            capture_output=True,
            text=True,
            timeout=60,
        )

        if result.returncode != 0:
            raise AssertionError(f"PHP harness gagal: {result.stderr.strip()}")

        cls.mapping = json.loads(result.stdout)

    def test_public_assets_go_to_laravel_docroot(self):
        for name in ["public/index.php", "public/.htaccess", "public/build/manifest.json"]:
            with self.subTest(name=name):
                entry = self.mapping[name]
                self.assertTrue(entry["allowed"])
                self.assertEqual(entry["base"], "public")
                self.assertEqual(entry["relative"], name[len("public/"):])

    def test_application_code_goes_to_app_root(self):
        for name in ["artisan", "app/Models/User.php", "vendor/autoload.php", "routes/web.php"]:
            with self.subTest(name=name):
                entry = self.mapping[name]
                self.assertTrue(entry["allowed"])
                self.assertEqual(entry["base"], "app-root")
                self.assertEqual(entry["relative"], name)

    def test_public_htaccess_is_deployed_but_root_htaccess_is_not(self):
        # `public/.htaccess` milik Laravel dan memang harus ikut ter-deploy.
        self.assertTrue(self.mapping["public/.htaccess"]["allowed"])
        # `.htaccess` root mengatur routing SPA; menimpanya akan mematikan situs.
        self.assertFalse(self.mapping[".htaccess"]["allowed"])

    def test_secrets_runtime_state_and_helpers_are_refused(self):
        for name in [
            ".env",
            "storage/logs/laravel.log",
            "bootstrap/cache/config.php",
            "php.ini",
            ".user.ini",
            "public/cpanel-deploy.php",
            "../escape.php",
            "app/../../escape.php",
            "/absolute.php",
            "public",
        ]:
            with self.subTest(name=name):
                self.assertFalse(self.mapping[name]["allowed"], f"{name} harus ditolak")


APK_HARNESS = r"""require $argv[1];

$cases = json_decode($argv[2], true);
$out = [];
foreach ($cases as $case) {
    $result = resolve_apk_destination($case, '/srv/webroot');
    $out[$case] = [
        'allowed' => $result !== null,
        'base' => $result === null ? null : $result[0],
        'relative' => $result === null ? null : $result[1],
    ];
}
echo json_encode($out);
"""


@unittest.skipIf(shutil.which("php") is None, "PHP CLI tidak tersedia")
class ApkDestinationMappingTests(unittest.TestCase):
    def test_apk_lands_in_downloads_folder_under_web_root(self):
        result = subprocess.run(
            ["php", "-r", APK_HARNESS, LIB.as_posix(), json.dumps(["BAGEUR-1.0.620.apk"])],
            capture_output=True, text=True, timeout=60,
        )
        self.assertEqual(result.returncode, 0, result.stderr.strip())
        mapping = json.loads(result.stdout)["BAGEUR-1.0.620.apk"]
        self.assertTrue(mapping["allowed"])
        self.assertEqual(mapping["base"], "/srv/webroot")
        self.assertEqual(mapping["relative"], "downloads/BAGEUR-1.0.620.apk")

    def test_apk_rejects_paths_outside_top_level_apk(self):
        rejected = [
            "../escape.apk",
            "sub/BAGEUR-1.0.620.apk",
            "downloads/BAGEUR-1.0.620.apk",
            "BAGEUR-1.0.620.php",
            ".hidden.apk",
            "BAGEUR-1.0.620.txt",
            "",
        ]
        result = subprocess.run(
            ["php", "-r", APK_HARNESS, LIB.as_posix(), json.dumps(rejected)],
            capture_output=True, text=True, timeout=60,
        )
        self.assertEqual(result.returncode, 0, result.stderr.strip())
        mapping = json.loads(result.stdout)
        for name in rejected:
            with self.subTest(name=name):
                self.assertFalse(mapping[name]["allowed"], f"{name} harus ditolak")


STALE_HARNESS = r"""require $argv[1];

$cases = json_decode($argv[2], true);
$out = [];
foreach ($cases as $case) {
    $out[] = array_values(stale_entries($case['previous'], $case['current']));
}
echo json_encode($out);
"""

@unittest.skipIf(shutil.which("php") is None, "PHP CLI tidak tersedia")
class StaleEntryTests(unittest.TestCase):
    def test_only_previously_deployed_entries_missing_from_new_archive_are_stale(self):
        cases = [
            {"previous": ["a.php", "b.php"], "current": ["b.php", "c.php"]},
            {"previous": [], "current": ["a.php"]},
            {"previous": ["a.php"], "current": ["a.php"]},
            {"previous": ["a.php", "a.php", "b.php"], "current": ["b.php"]},
            {"previous": ["a.php"], "current": []},
        ]
        result = subprocess.run(
            ["php", "-r", STALE_HARNESS, LIB.as_posix(), json.dumps(cases)],
            capture_output=True,
            text=True,
            timeout=60,
        )
        if result.returncode != 0:
            raise AssertionError(f"PHP harness gagal: {result.stderr.strip()}")

        self.assertEqual(
            json.loads(result.stdout),
            [
                ["a.php"],
                [],
                [],
                ["a.php"],
                ["a.php"],
            ],
        )

WEB_HARNESS = r"""require $argv[1];

$cases = json_decode($argv[2], true);
$out = [];
foreach ($cases as $case) {
    $result = resolve_web_destination($case, '/srv/web');
    $out[$case] = [
        'allowed' => $result !== null,
        'base' => $result === null ? null : $result[0],
        'relative' => $result === null ? null : $result[1],
    ];
}
echo json_encode($out);
"""


@unittest.skipIf(shutil.which("php") is None, "PHP CLI tidak tersedia")
class WebTargetMappingTests(unittest.TestCase):
    """Arsip SPA harus mendarat di docroot, bukan di `api/`."""

    @classmethod
    def setUpClass(cls):
        cases = [
            "index.html",
            "assets/index-abc.js",
            "sw.js",
            "manifest.webmanifest",
            "icons/icon-192.png",
            "api/index.php",
            "api/public/cpanel-deploy.php",
            ".env",
            "storage/logs/laravel.log",
            ".htaccess",
            "php.ini",
            ".user.ini",
            "../escape.html",
            "/absolute.html",
        ]

        result = subprocess.run(
            ["php", "-r", WEB_HARNESS, LIB.as_posix(), json.dumps(cases)],
            capture_output=True,
            text=True,
            timeout=60,
        )

        if result.returncode != 0:
            raise AssertionError(f"PHP harness gagal: {result.stderr.strip()}")

        cls.mapping = json.loads(result.stdout)

    def test_spa_files_go_to_the_web_root(self):
        for name in [
            "index.html",
            "assets/index-abc.js",
            "sw.js",
            "manifest.webmanifest",
            "icons/icon-192.png",
        ]:
            with self.subTest(name=name):
                entry = self.mapping[name]
                self.assertTrue(entry["allowed"])
                self.assertEqual(entry["base"], "/srv/web")
                self.assertEqual(entry["relative"], name)

    def test_spa_archive_can_never_touch_backend_or_server_state(self):
        for name in [
            "api/index.php",
            "api/public/cpanel-deploy.php",
            ".env",
            "storage/logs/laravel.log",
            ".htaccess",
            "php.ini",
            ".user.ini",
            "../escape.html",
            "/absolute.html",
        ]:
            with self.subTest(name=name):
                self.assertFalse(self.mapping[name]["allowed"], f"{name} harus ditolak")


if __name__ == "__main__":
    unittest.main()
