import tempfile
import threading
import unittest
from contextlib import closing
from pathlib import Path
from unittest.mock import patch

import worker


class StopRecordingsTest(unittest.TestCase):
    def test_reset_during_render_preserves_files_and_new_jobs(self):
        with tempfile.TemporaryDirectory() as folder, \
                patch.object(worker, "DATABASE", str(Path(folder) / "jobs.sqlite3")), \
                patch.object(worker, "OUTPUT", Path(folder)), closing(worker.connect()) as db:
            db.execute("""CREATE TABLE jobs (key TEXT, voice TEXT, text TEXT, seed INTEGER,
                       model TEXT, prompt TEXT, error TEXT, retries INTEGER DEFAULT 0, UNIQUE(key, voice))""")
            phrase = {"text": "Bonjour.", "voices": ["lea", "paul"]}
            worker.enqueue([phrase], False, "drama-3")
            with db:
                db.execute("UPDATE jobs SET prompt='rendering' WHERE voice='lea'")
                db.execute("INSERT INTO jobs (key, voice, error) VALUES ('failed', 'lea', 'error')")
                db.execute("INSERT INTO jobs (key, voice, prompt) VALUES ('lesson', 'dialogue', 'other')")
            old_job = db.execute("SELECT * FROM jobs WHERE prompt='rendering'").fetchone()
            recording = worker.destination(old_job["key"], "lea")
            recording.parent.mkdir()
            recording.write_bytes(b"finished recording")

            def finish_cancelled_take(prompt, output):
                self.assertEqual(worker.stop_recordings(), 3)
                self.assertEqual(worker.stop_recordings(), 0)
                self.assertEqual(worker.enqueue([phrase], False, "drama-3"), 1)
                self.assertEqual(worker.enqueue([{"text": phrase["text"], "voices": ["lea"]}], True, "drama-3"), 1)
                return b"late audio"

            interrupted = threading.Event()
            with patch.object(worker.comfy, "result", side_effect=finish_cancelled_take), \
                    patch.object(worker, "cancel_prompt", side_effect=lambda _: interrupted.set()) as cancel:
                worker.render(db, old_job)
                self.assertTrue(interrupted.wait(2))
                cancel.assert_called_once_with("rendering")
            self.assertEqual(recording.read_bytes(), b"finished recording")
            self.assertEqual([tuple(row) for row in db.execute("SELECT voice, prompt FROM jobs ORDER BY voice")],
                             [("dialogue", "other"), ("lea", None), ("paul", None)])


if __name__ == "__main__":
    unittest.main()
