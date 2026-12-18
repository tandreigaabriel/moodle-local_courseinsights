# Changelog

## Unreleased

- Saving the plugin settings with an empty licence key no longer clears an existing activation.

## 1.1.0

### Access
- Editing teachers (and any role with `local/courseinsights:view` in a course) can now open the dashboard, course detail, student report, interventions and exports for their own courses. `view`, `export`, `viewrisk` and `createintervention` are course-level capabilities; `manage`, `manageinterventions`, `viewprivatenotes` stay site-level. Site Overview still needs `view` at system level.
- Common tab bar on every plugin page; hidden courses are shown only to users with `moodle/course:viewhiddencourses` (badge "Hidden"), consistently in lists, totals, pagination, course detail and Site Overview.

### Metrics
- One definition of "enrolled students" (distinct users with a student role, suspended and deleted accounts excluded; All / Active / Inactive) shared by the dashboard, course detail, Site Overview and exports.
- The cohort filter now restricts the population of every metric, including course detail; cohort validation on every entry point.
- "Completed in period" column and KPI; every KPI label states its scope: "(all time)", "(selected period)" or a fixed window (see README, "What each metric means").
- New setting `inactivitydays` (empty = 14) with an "Inactive N+ days" column and an "inactive only" filter on course detail; exports from course detail keep all filters.
- Site Overview: nightly snapshot served from cache with `all` and `visible-only` KPI sets, enrolment status filter (All / Active / Inactive) above the top-10 tables, daily activity aggregated in SQL batches.
- Per-request permission cache for course access checks.

### Dashboard redesign
- Reusable KPI tiles (design tokens, `DESIGN.md`) on the dashboard and Site Overview; comparison deltas with screen-reader text.
- Course cards: teacher line, health badge, four key metrics with scope hints, footer pinned to the card bottom.
- Mobile: filters collapsed by default (44 px toggle, `aria-expanded`), fixed-height chart with an empty state, no horizontal scroll on the dashboard, Site Overview or course detail at 375 px; Site Overview 4+3 KPI grid; top-10 tables wrap headers at spaces.

### Fixes
- KPI tiles and the XLSX export are rebuilt on every AJAX refresh (sort, pagination, date presets).
- Course detail of a hidden course, snapshot recomputed per request, KPI leak for users without `viewhiddencourses`, empty-cohort notice, cohort heatmap full-log scan.
- Teacher / Teachers label follows the number of teachers, not a comma in a name.

- Accessibility (axe, 05.12): grade distribution counts/labels, the "not started" badge, sub-tabs and muted text use #595959 (≥ 6.2:1 on their backgrounds); the status filter (interventions), the period filter (intervention reports) and the threshold / weight / enabled controls on Risk rules have accessible names. axe: 0 issues on all 9 plugin pages.

### Tests
- PHPUnit 72 tests / 282 assertions (1.0.2: 49 / 111); Behat 11 scenarios / 106 steps; phpcs moodle-extra 0 errors; moodlecheck 0.

## 1.0.2

- Copyright holder: TAG Digital Solutions Ltd.
