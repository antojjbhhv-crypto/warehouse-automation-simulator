# Stage 7.2 — Demo video script

- **Target length:** 2:25 (recorded cut: 2:25)
- **Format:** MP4, 1920×1080, 30 FPS
- **Language:** German subtitles; the required disclaimer stays in English
- **Voiceover:** optional; the subtitles are the primary text

## Required disclaimer

Show this text at the start and repeat a short version at the end:

> Educational software-only warehouse automation simulator. No real PLC,
> conveyor, motor, sensor or industrial equipment control.

## Shot list

| Time | Picture | Action | German subtitle |
|---|---|---|---|
| 0:00–0:15.067 | Title card over the running dashboard | Show project name and the educational disclaimer | **Warehouse Automation Simulator** — Eine Lehrsimulation für Fördertechnik und Sortierung. Keine Steuerung realer Anlagen. |
| 0:15.067–0:35.600 | Dashboard, desktop | Show line status, queue, processed items, faults and the live API indicator | Das Dashboard zeigt den Anlagenzustand, die Warteschlange und alle Ereignisse in Echtzeit. |
| 0:35.600–1:00.633 | `Warenbestand` / inventory view | Open the inventory and point to the item and sorting-operation data | Artikel und Sortieroperationen werden über die HTTP-API geladen — nicht direkt aus der Datenbank. |
| 1:00.633–1:33.767 | Dashboard controls and event log | Start the line, use single-step processing three times, then show the new events and sorted lanes | Start, Einzelschritt und Sortierung nach A, B oder C. Fehlerhafte Artikel gehen in die REJECT-Zone. |
| 1:33.767–1:54.433 | FastAPI Swagger UI | Transition starts at 1:33.767; the page is fully visible at 1:34.533. Show the main endpoint groups without executing a request. | FastAPI stellt die Schnittstelle mit OpenAPI und Swagger UI bereit. Status, Artikel und Steuerung sind dokumentiert. |
| 1:54.433–2:14.433 | PostgreSQL / Docker Compose | Show `docker compose ps`, healthy PostgreSQL/API and the applied migration | PostgreSQL 17 speichert den Zustand. Alembic migriert das Schema; Docker Compose startet Datenbank, Migration und API. |
| 2:14.433–2:25.000 | Closing card | Show the technology stack and close with the disclaimer | Python, FastAPI, PostgreSQL, PHP, 1C, Docker und CI. Eine Lehrsimulation — kein Ersatz für eine industrielle Steuerung. |

The optional 1C:Enterprise block was omitted from this cut because no live 1C
configuration was available. The recording moves directly from Docker Compose
to the closing card; no substitute 1C screen was created.

## Recording rules

- Capture only the running project: dashboard, API, terminal output or the real
  1C configuration.
- Do not show `.env` files, passwords, tokens, personal data or private network
  addresses.
- Do not reset the main database, test database, Docker volumes or containers.
  Normal demo operations (start, step, item intake) are allowed.
- Keep the browser at 100% zoom and use a clean window without unrelated tabs.
- Prefer straight cuts and readable pauses; no speed ramps or staged animation.
- Keep the video outside Git until publication is agreed.

## Suggested live sequence

1. Open the dashboard and let the state load.
2. Start the conveyor and make three single steps so the event log is populated.
3. Open the inventory view and return to the overview.
4. Open Swagger UI and show the main endpoint groups. The recorded cut does not
   execute a request; do not imply that one was run.
5. Show the Compose services only if the terminal can be captured cleanly.
6. Omit 1C unless the real configuration is running. This cut omits it and does
   not use a substitute screen.

## Recorded cut

- File: `docs/reviews/warehouse-automation-week7-stage7.2-demo-r4.mp4`
- Duration: 00:02:25.00; H.264, 1920×1080, 30 FPS, no audio
- Subtitles: German, burned in; source file `docs/stage7.2/demo.srt`
- Timing: the Swagger transition starts at 00:01:33.767 and the page is fully
  visible at 00:01:34.533; Docker starts at 00:01:54.433 and the closing card at
  00:02:14.433. The final card lasts 10.567 seconds.
- SHA256: `EE06677C43356E3EF6AFBD49ECE00FAB0902AA65F339F8BEAF41A5A5C6B74269`
- The dashboard, inventory, Swagger and Docker terminal scenes are real captures
  of the running project.
- The Swagger scene shows the endpoint list only; no request is executed in this
  cut.
- The optional 1C scene is omitted because no live 1C configuration was available
  in this session. The 1C contract and configuration dump remain in the docs.
- The Docker scene is a still from a real terminal capture, not a recreated UI.
- The static closing card was shortened from about 35 seconds to 10.567 seconds.
