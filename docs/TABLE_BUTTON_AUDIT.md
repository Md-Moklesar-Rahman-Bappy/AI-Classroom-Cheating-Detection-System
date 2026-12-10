# Table & Button Audit — 2026-12-10

Scope: every implemented index/show page listed in FULL_DASHBOARD_UX_FUNCTIONAL_AUDIT.md. Verified by code inspection against routes/policies/route-middleware, by the Pest suite (258 baseline + new tests), and by browser loads (all listed pages HTTP 200 at 9 viewports).

## Tables
| Table | SL # | Headings | Search/filter | Pagination | Row actions | Empty state | Mobile |
|---|---|---|---|---|---|---|---|
| Video Assets | — (card index w/ counts) | yes | via controller filters | yes (10) | View/Analyze/Overlay/Edit/Delete, policy-gated; Analyze replaced by "Re-upload required" when file missing | yes | card list |
| Analysis Jobs | yes | yes | status filters in view | yes | View/Report/Retry/Cancel/Sync per status+role | yes | responsive wrapper |
| Detection Events | yes | yes | review_status etc. | yes | View/Review/Delete (admins), bulk bar role-gated | yes | responsive wrapper |
| Incidents | yes | yes | queue filters | yes | Open incident | yes (with link to raw events) | responsive wrapper |
| Evidence | yes | yes | filters | yes | View/Download/Delete/bulk | yes | responsive wrapper |
| Reports | yes | yes | search/status/source_type | yes (15) | Report/Events/Evidence per job | yes | responsive wrapper |
| Trash | yes (`firstItem()+i`) | yes | `q` + type | yes (15, tested) | Restore/Delete-permanently or explained disabled buttons | yes | dedicated mobile cards |
| Users | yes | yes | — | yes | View/Edit/Delete (system_admin only) | yes | responsive wrapper |
| Audit Logs | yes | yes | filters | yes | read-only | yes | responsive wrapper |
| Model Versions | yes | yes | — | yes | View/Edit/Delete | yes | responsive wrapper |
| Exam Rooms / Sessions / Cameras | yes | yes | basic filters | yes | View/Edit/Delete per controller guards | yes | responsive wrapper |

Finding: no table rendered a button for a non-existent route (all `route()` names resolve; sidebar/dropdown links were the exception — see below).

## Buttons — defects found & fixed
1. **Sidebar/footer/dropdown links shown to unauthorized roles** (Live, Evidence, Trash, Reports, Audit Logs, Video Assets, Analysis Jobs always visible; Users gated by `@can viewAny User` although no `UserPolicy` exists, so it never showed — while the route requires `system_admin`). Fixed: visibility now mirrors route middleware/policies; `aria-current="page"` on the active link.
2. **Trash disabled buttons** already carried a `title`, but the reason was tooltip-only on desktop. Now the category label ("Missing physical file", "Restore parent first", "retention restricted", …) is visible text next to the badge on both desktop and mobile cards, and the permanent-deletion eligibility is shown explicitly ("Permanent delete: eligible" vs restricted + category).
3. Bulk-action buttons in Trash remain disabled until a selection exists (intentional; count text updates live) — unchanged, works.

## Classification summary
- **Working**: View/Create/Edit/Update/Delete/Restore/Retry/Cancel/Review/Export(Download)/Search/Filter/Reset/Pagination on all modules above (suite-covered).
- **Disabled intentionally with explanation**: Trash Restore (parent deleted / missing file), Trash permanent delete (retention/linked/protected history), Analyze on video assets whose physical file is missing ("Re-upload required"), bulk actions with no selection.
- **Unauthorized → hidden** (improved): sidebar modules beyond the user's role.
- **Broken found**: none by route-name resolution; the one runtime 500 seen in-browser (`/video-assets`) was the stale-OPcache dev-server artefact, not a button/route defect (fresh render + OPcache-off server both 200).

## Accessibility notes (practical WCAG 2.1 AA alignment, not certification)
- Skip link, labelled search/filter inputs, table `<caption>` (visually hidden where needed), `scope="col/row"`, focus-visible rings, `aria-live` help-search status, accordion buttons with `aria-expanded/controls`, status conveyed by text + colour (not colour alone) in Trash badges. Remaining gaps: some legacy index tables rely on `title` attributes for truncation detail; formal screen-reader testing was not performed.
