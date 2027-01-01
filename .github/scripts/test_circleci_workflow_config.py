"""Guard konfigurasi workflow deploy di CircleCI.

BAGEUR memakai CircleCI sebagai satu-satunya jalur CI (GitHub Actions
billing-locked). Test ini mengunci rantai deploy agar tidak mati diam-diam:
job deploy harus main-only, menunggu test hijau, dan berhenti cepat bila
endpoint belum terpasang.
"""

import re
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
CONFIG = ROOT / ".circleci" / "config.yml"


def _config() -> str:
    return CONFIG.read_text()


def _job_block(text: str, name: str) -> str:
    """Ambil blok `name:` sampai job berikutnya (indentasi 2 spasi)."""
    match = re.search(rf"^  {re.escape(name)}:\n(.*?)(?=^  \S)", text, re.MULTILINE | re.DOTALL)
    assert match, f"job {name} tidak ditemukan"
    return match.group(0)


class CircleCiDeployConfigTests(unittest.TestCase):
    def test_deploy_job_is_main_only_and_requires_green_tests(self):
        workflow = _config().split("workflows:", 1)[1]
        self.assertIn("deploy-cpanel:", workflow)
        deploy = workflow.split("deploy-cpanel:", 1)[1]
        self.assertIn("requires:", deploy)
        self.assertIn("backend", deploy)
        self.assertIn("deploy-tooling", deploy)
        self.assertIn("only: main", deploy)

    def test_deploy_job_fails_fast_without_secret_or_endpoint(self):
        block = _job_block(_config(), "deploy-cpanel")
        preflight = block.index("Preflight deploy secret")
        upload = block.index("Build backend arsip + upload HMAC")
        self.assertLess(preflight, upload, "preflight harus sebelum upload")
        self.assertIn("CPANEL_DEPLOY_SECRET", block)
        self.assertIn("CPANEL_DEPLOY_ENDPOINT", block)

    def test_deploy_job_checks_endpoint_reachability_before_upload(self):
        block = _job_block(_config(), "deploy-cpanel")
        preflight = block.index("Preflight endpoint reachability")
        upload = block.index("Build backend arsip + upload HMAC")
        self.assertLess(preflight, upload)
        self.assertIn('"$G" != "405"', block)
        self.assertIn('"$P" != "403"', block)

    def test_android_job_clears_app_version_cache_after_uploading_apk(self):
        block = _job_block(_config(), "android")
        upload = block.index("Upload APK ke server")
        clear = block.index("Hapus cache versi aplikasi")
        self.assertLess(upload, clear, "clear cache harus setelah upload APK")
        step = block[clear:]
        self.assertIn("/maintenance/app-release/clear-cache", step)
        self.assertIn("X-Deploy-Maintenance-Token", step)
        self.assertIn("DEPLOY_MAINTENANCE_TOKEN", step)
        self.assertIn("POST", step)

    def test_android_job_runs_after_backend_deploy_so_cache_endpoint_exists(self):
        workflow = _config().split("workflows:", 1)[1]
        android = workflow.split("- android:", 1)[1]
        self.assertIn("deploy-cpanel", android, "android harus menunggu deploy-cpanel agar endpoint clear-cache sudah terpasang")

    def test_android_job_builds_signed_aab_for_play_store(self):
        block = _job_block(_config(), "android")
        self.assertIn("bundleRelease", block)
        self.assertIn("outputs/bundle/release", block)
        self.assertIn("BAGEUR-${VERSION}.aab", block)
        self.assertIn("BAGEUR-*.aab", block)
        release = block[block.index("GitHub Release"):block.index("Upload APK ke server")]
        self.assertIn("$AAB", release)

    def test_android_job_uploads_aab_to_play_internal_track(self):
        block = _job_block(_config(), "android")
        release = block.index("GitHub Release")
        play = block.index("Upload AAB ke Play Store")
        self.assertLess(release, play, "upload Play Store harus setelah AAB dibuat")
        step = block[play:]
        self.assertIn("PLAY_SERVICE_ACCOUNT_JSON_B64", step)
        self.assertIn("upload_play_store.mjs", step)
        self.assertIn("PLAY_TRACK:-internal", step)
        self.assertIn("BAGEUR-*.aab", step)
        self.assertIn("exit 0", step)

    def test_frontend_job_runs_play_store_uploader_tests(self):
        block = _job_block(_config(), "frontend")
        self.assertIn("node --test .github/scripts/test_upload_play_store.mjs", block)

    def test_no_ftp_credentials_anywhere(self):
        text = _config()
        self.assertNotIn("CPANEL_FTP_PASSWORD", text)
        self.assertNotIn("ftps_deploy.py", text)


if __name__ == "__main__":
    unittest.main()
