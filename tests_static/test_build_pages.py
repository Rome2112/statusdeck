import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

from scripts.build_pages import (
    build_report,
    check_endpoint,
    render_dashboard,
    update_history,
    validate_public_url,
    write_site,
)


class StaticPagesTests(unittest.TestCase):
    def test_private_targets_are_rejected_without_network_requests(self):
        with self.assertRaisesRegex(ValueError, "Private and reserved"):
            validate_public_url("http://127.0.0.1/admin")

    def test_report_and_site_include_status_json_badge_and_escaped_values(self):
        monitors = [{
            "id": "api",
            "name": "<API>",
            "url": "https://example.com/health",
            "expected_status": 200,
            "timeout": 8,
        }]
        state = {}
        update_history(monitors, state, "2026-12-19T15:00:00Z", {
            "api": {
                "status": "up",
                "is_up": True,
                "status_code": 200,
                "latency_ms": 42,
                "error": None,
            },
        })
        report = build_report(monitors, state, "2026-12-19T15:00:00Z")
        html = render_dashboard(report)

        self.assertEqual(report["status"], "operational")
        self.assertIn("&lt;API&gt;", html)
        self.assertIn("last 30 checks", html)

        with tempfile.TemporaryDirectory() as temporary_directory:
            output = Path(temporary_directory)
            write_site(output, report)
            self.assertTrue((output / "index.html").is_file())
            self.assertTrue((output / "status.json").is_file())
            self.assertTrue((output / "badge" / "api.svg").is_file())

    @patch("scripts.build_pages._request_status")
    def test_head_method_not_allowed_falls_back_to_get(self, request_status):
        request_status.side_effect = [(405, "HTTP 405"), (200, None)]
        result = check_endpoint({
            "url": "https://example.com/health",
            "expected_status": 200,
            "timeout": 8,
        })

        self.assertTrue(result["is_up"])
        self.assertEqual([call.args[1] for call in request_status.call_args_list], ["HEAD", "GET"])

    def test_status_transitions_open_and_resolve_incidents(self):
        monitor = {"id": "api"}
        state = {}
        update_history([monitor], state, "2026-12-19T15:00:00Z", {
            "api": {"status": "up", "is_up": True, "status_code": 200, "latency_ms": 40, "error": None},
        })
        update_history([monitor], state, "2026-12-19T15:05:00Z", {
            "api": {"status": "down", "is_up": False, "status_code": 503, "latency_ms": 55, "error": "HTTP 503"},
        })
        update_history([monitor], state, "2026-12-19T15:10:00Z", {
            "api": {"status": "up", "is_up": True, "status_code": 200, "latency_ms": 41, "error": None},
        })

        incident = state["monitors"]["api"]["incidents"][0]
        self.assertEqual(incident["duration_seconds"], 300)
        self.assertEqual(incident["resolved_at"], "2026-12-19T15:10:00Z")


if __name__ == "__main__":
    unittest.main()
