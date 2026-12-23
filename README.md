# AI SCORM Voiceover (local_chirpvoice)

Adds a natural-sounding AI voiceover to Articulate Rise 360 and other SCORM packages in Moodle, so learners can listen to lesson text read aloud.

## Summary

AI SCORM Voiceover adds a floating Voiceover toolbar to the Moodle SCORM player. Learners press Play and each heading, paragraph and bullet on the current lesson page is read aloud in a high-quality AI voice, with the section being read highlighted on screen.

## Description

The plugin detects the SCORM lesson content inside the Moodle player (including Articulate Rise 360's nested frames), splits it into readable sections and sends each section to the LMS Labs text-to-speech service, which generates the audio using Google Chirp 3 HD voices. Image captions, labels and navigation text are skipped so only real lesson content is narrated.

Administrators choose which voices and accents are available, and teachers can set the voice and accent for their own course. Learners can slow down or speed up the narration without any change in pitch. Usage is charged from the site's LMS Labs credit balance — 1-5 credits per paragraph depending on its length, charged on first play only (repeat plays are free).

## Features

- One-click Play, Pause/Resume and Stop toolbar in the SCORM player
- Current section highlighted and scrolled into view while it is read
- Eight Chirp 3 HD voices and 30+ accents, controlled by the administrator
- Per-course voice and accent settings for teachers
- Playback speed control (0.9×, 1×, 1.1×) with no pitch distortion
- Gap-free playback: the next section is fetched while the current one plays
- Clear on-screen messages if voiceover is unavailable (for example, out of credits)

## Requirements

- Moodle 4.3 or later (uses the Moodle hook system)
- An LMS Labs account with a Site ID, API key and voiceover credits
- SCORM packages served from the same domain as Moodle (standard Moodle SCORM activities)
- Users need the `local/chirpvoice:use` capability in the course (given to students, teachers and managers by default)

## Installation

1. Install the ZIP via Site administration > Plugins > Install plugins, or extract it to `local/chirpvoice`.
2. Complete the upgrade from Site administration > Notifications.

## Configuration

1. Go to Site administration > Plugins > Local plugins > AI SCORM Voiceover.
2. Tick Enabled.
3. Enter your Site ID and API key (or configure them once in the AI Grader Central Config plugin).
4. Choose the allowed voices and accents and the site defaults.
5. Teachers can set the voice and accent for a course from the gear icon on the Voiceover toolbar.

## Privacy

Lesson text is sent to the LMS Labs text-to-speech service to generate audio. No learner personal data is sent.

## Licence

GNU GPL v3 or later.
