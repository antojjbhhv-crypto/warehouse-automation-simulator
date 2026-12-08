# Stage 7.2 — Screenshot inventory

- **Date:** 2026-12-08
- **Source revision:** `64abed1`
- **Purpose:** select only real, current screenshots for the portfolio demo

## Existing assets

| File | Dimensions | Bytes | Git | Assessment |
|---|---:|---:|---|---|
| `dashboard-4.2.png` | 1440×1600 | 350 437 | tracked | Older Russian read-only dashboard. Byte-identical to `stage4.2.1-before.png`. Historical reference only. |
| `stage4.2.1-before.png` | 1440×1600 | 350 437 | untracked | Duplicate of `dashboard-4.2.png`. Historical reference only. |
| `stage4.2.1-after-desktop.png` | 1600×1500 | 179 302 | untracked | Intermediate German dashboard revision. Superseded. |
| `stage4.2.1-after-mobile.png` | 500×1600 | 104 380 | untracked | Intermediate mobile revision. Superseded. |
| `stage4.2.1-after-mobile-controls.png` | 500×1600 | 53 111 | untracked | Intermediate mobile crop. Superseded. |
| `stage4.2.1-after-mobile-full.png` | 500×3400 | 170 121 | untracked | Intermediate full mobile page. Superseded. |
| `stage4.2.1-de-desktop.png` | 1600×1500 | 176 922 | tracked | Final German desktop design at Stage 4.2.1. Replaced by the 1920×1080 capture below. |
| `stage4.2.1-de-mobile.png` | 500×1600 | 105 197 | tracked | Final German mobile design at Stage 4.2.1. Replaced by the current capture below. |
| `stage4.2.1-de-mobile-full.png` | 500×3400 | 173 619 | tracked | Final full mobile page at Stage 4.2.1. Replaced by the current capture below. |

The temporary `dashboard-current-1920.png` and the recording contact sheets are
working files outside the repository and are not part of the final set.

## Final screenshots

All images were captured from the running FastAPI + PostgreSQL + PHP stack after
three real single-step operations. No mockups or recreated UI were used.

| File | Dimensions | Bytes | SHA256 |
|---|---:|---:|---|
| `dashboard-desktop.png` | 1920×1080 | 140 798 | `266F73A301DDEBF1725F032CEE86B0A88254B009A8B90221EEF6E8CB727373E4` |
| `dashboard-mobile.png` | 500×1600 | 107 388 | `3325B0511779BC3B09403A51361AA9B96623628EDC8EB94B6E0F3A219666163E` |
| `dashboard-mobile-full.png` | 500×2900 | 173 381 | `9FBCE2F9AFA93DCA3ED86BEC03398783FC0D1596AE87D48746A013F47849EA37` |
| `inventory-desktop.png` | 1920×1080 | 93 643 | `197BFF99F9E22774244BB64D9E24225CC8576221EA2ABC636D120E0624310B2C` |
| `api-swagger.png` | 1920×1080 | 72 160 | `95632D8BCA07E9C634004E9397CB749EB9EA4BFC34E6748FE67EE7E7F729C31B` |
| `simulator-events.png` | 907×798 | 79 496 | `0743C2CBE4C902E4A3FACC3C2C548B8BBE6ECB75E9E31D2C324764F5C46DEA8C` |
| `docker-compose-status.png` | 1550×830 | 37 711 | `6FCE5B7BD77CBD47CA228CD17E8BEE9A11587619703E9B5822407ECD12B10D3B` |

## Conditional asset not produced

`1c-exchange.png` was not created: no live 1C:Enterprise configuration was
running during this session. The documented HTTP/JSON contract and the real 1C
configuration dump remain in `docs/integration-1c.md` and `docs/stage5.1.2/`.
The video therefore omits the optional 1C scene, as allowed by the Stage 7.2
plan.

## Final video

- File: `docs/reviews/warehouse-automation-week7-stage7.2-demo-r4.mp4`
- Format: H.264 MP4, 1920×1080, 30 FPS
- Duration: 00:02:25.00
- Audio: none
- Subtitles: German, burned in; source in `docs/stage7.2/demo.srt`
- Timing: Swagger transition starts at 00:01:33.767, page fully visible at
  00:01:34.533, Docker at 00:01:54.433, closing card at 00:02:14.433; the final
  card lasts 10.567 seconds
- Size: 3 169 732 bytes
- SHA256: `EE06677C43356E3EF6AFBD49ECE00FAB0902AA65F339F8BEAF41A5A5C6B74269`

## Current live state after capture

The demo used normal simulator operations only: three items were processed and
two remain in the queue. The line is running. No database reset, volume removal
or container/volume cleanup was performed. The Docker terminal capture is from
the same running stack.
