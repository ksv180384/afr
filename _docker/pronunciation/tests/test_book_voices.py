import unittest
from unittest.mock import patch

import numpy as np

import books
import comfy


class BookVoicesTest(unittest.TestCase):
    def graph(self, parts):
        with patch.object(comfy, "request", return_value=b'{"prompt_id":"test"}') as submit:
            self.assertEqual(books.submit_parts(parts), "test")
            path, job = submit.call_args.args
            self.assertEqual(path, "/prompt")
            return job["prompt"]

    def test_wolf_and_narrator_have_separate_voice_inputs(self):
        parts = books.voice_parts("— Eh bien ! dit le Loup, je veux l’aller voir aussi.", "wolf", "dit le Loup,")
        graph = self.graph(parts)
        for i, speaker in enumerate(["wolf", "paul", "wolf"]):
            line = graph[f"codes{i}"]["inputs"]
            self.assertEqual(line["voices.voice0"], [speaker, 0])
            self.assertNotIn("voices.voice1", line)
            self.assertEqual(books.WOLF_STYLE in line["text"], speaker == "wolf")
            self.assertEqual(graph[f"take{i}"]["inputs"]["audio"], [f"decode{i}", 0])
        source = graph["wolf"]["inputs"]["audio"][0]
        self.assertEqual(graph[source]["inputs"]["audio"], "AFR_Wolf_3_reference.flac")
        self.assertEqual(graph["wolf"]["inputs"]["transcript"], books.WOLF_REFERENCE[1])

    def test_wolf_is_absent_from_lessons_and_other_book_voices(self):
        self.assertNotIn("wolf", comfy.REFERENCES)
        dialogue = comfy.drama_dialogue([("Paul", "Bonjour !")], 42)
        self.assertNotIn("wolf", dialogue)
        self.assertEqual(dialogue["codes"]["inputs"]["text"], "<|speaker:1|> Bonjour ! [language: fr]")
        graph = self.graph([("lea", "Bonjour !")])
        self.assertNotIn("wolf", graph)
        self.assertEqual(graph["codes0"]["inputs"]["voices.voice0"], ["lea", 0])
        self.assertIn("3", graph)

    def test_characters_use_their_own_reference_only_in_books(self):
        for voice in ("fairy", "elder", "younger", "cat", "marquis", "king", "ogre", "villager",
                      "loisel", "forestier", "jeweller"):
            with self.subTest(voice=voice):
                self.assertNotIn(voice, comfy.REFERENCES)
                parts = books.voice_parts("Moi, dit-elle, je pars.", voice, "dit-elle,")
                graph = self.graph(parts)
                self.assertEqual(set(graph) & set(books.BOOK_REFERENCES), {voice})
                audio, transcript = books.BOOK_REFERENCES[voice]
                source = graph[voice]["inputs"]["audio"][0]
                self.assertEqual(graph[source]["inputs"]["audio"], audio)
                self.assertEqual(graph[voice]["inputs"]["transcript"], transcript)
                for i, speaker in enumerate([voice, "paul", voice]):
                    line = graph[f"codes{i}"]["inputs"]
                    self.assertEqual(line["voices.voice0"], [speaker, 0])
                    self.assertNotIn(books.WOLF_STYLE, line["text"])

    def test_cat_dialogue_keeps_the_parenthetical_narrator_and_the_printed_name(self):
        text = "— Monsieur le marquis de Carabas (c’était le nom) m’a chargé de vous le présenter."
        parts = books.voice_parts(text, "cat", "(c’était le nom)")
        self.assertEqual([role for role, _ in parts], ["cat", "paul", "cat"])
        self.assertEqual(" ".join(phrase for _, phrase in parts), text)
        self.assertEqual(books.speech_text(parts[0][1]), "Monsieur le marquis de Caraba.")
        self.assertEqual(books.speech_text(parts[1][1]), "c’était le nom.")

    def test_gain_preserves_the_timing_and_waveform_of_the_selected_voice(self):
        samples = np.array([0, -500, 300, 1000, -2000, 0], dtype="<i2")
        result = np.frombuffer(books.level_book_voice(samples), dtype="<i2")
        np.testing.assert_allclose(result, samples * (result[3] / 1000), atol=1)
        self.assertGreater(result[3], 1000)
        loud = np.array([-32768, 0, 32767], dtype="<i2")
        scaled = np.frombuffer(books.level_book_voice(loud), dtype="<i2")
        self.assertLess(scaled[0], 0)
        self.assertGreater(scaled[2], 0)
        self.assertLessEqual(max(abs(scaled)), 30000)
