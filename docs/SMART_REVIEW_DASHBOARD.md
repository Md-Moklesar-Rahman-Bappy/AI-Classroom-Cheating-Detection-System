# Smart Review Dashboard

New routes (auth required, same posture as detection-events):
`GET /incidents` (`incidents.index`), `GET /incidents/{incident}` (`incidents.show`).

Index shows raw vs grouped counts and high/medium/low/pending/reviewed stats,
best-evidence links, priority reasons, and filters: event type, priority,
evidence quality, review status, track ID, job, time range (seconds).
**Default view = pending high+medium incidents**; low priority (including
informational D3 and diagnostic S3) is one filter/`show_all=1` away. Raw
events remain under Detection Events; incident detail lists linked raw events
with their review statuses/decisions and a playback link scoped to the
incident's job. Playback (`/playback/{video}`) now resolves events via
`VideoAsset → AnalysisJob → DetectionEvent`, defaults to the latest completed
job, offers a job selector, and never mixes jobs (previously it queried a
nonexistent `detection_events.video_asset_id` column and always errored/emptied).

Backward compatibility: no existing routes, views, reviews, or policies were
changed; grouping columns are additive and nullable.
