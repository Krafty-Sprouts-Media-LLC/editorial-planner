# Findings

What Editorial Planner met in Teme, and what it does until it changes.

- **A plugin can't move a draft between stages** (checked on 2.2.0 and 2.14.0; not filed yet). `ContentWriter` has no such method, and stages are fixed in the manifest, so a site can't make its own. From 0.2.0 Editorial Planner keeps statuses in its own table instead; the cost is that Teme's own lists and status menu don't show them. temecms/teme#606 is the open request for stages a site defines.
- **`PageRequest` doesn't say which of the plugin's permissions the person holds** (not filed yet), though `EditorPanelContext` and `JobContext` do. Editorial Planner uses one permission, and lets Teme's edit rule decide who may plan an article.
- **`ContentWriter::schedule()` always takes the latest version** (temecms/teme#1760; #1417 there asks for the scheduled version's ID), and `ItemSnapshot` doesn't say which one is scheduled. Editorial Planner keeps the revision `ContentScheduled` gave and refuses to move an article that has changed since. A save landing between that check and the call can still slip in. Editorial Planner sees it afterwards and says so, but can't undo it; only a way to change the time alone, or to name the version, would close that.
- **`ContentPublished` carries the draft's title** (not filed yet), which may be a later edit than the version that went live. Editorial Planner reads the public title from `ItemCardReader` instead.
- **Published dates before 2.4.0** aren't in what `ContentReader::published()` returns, so the calendar knows only what was published while Editorial Planner was on.
