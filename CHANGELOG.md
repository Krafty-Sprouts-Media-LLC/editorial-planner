# Changelog

## 0.2.3 - 2027-01-01

- Ready for Teme 5. It works on earlier versions as before.

## 0.2.2 - 2026-12-26

The first tagged release. Security fixes. Run the plugin's waiting migration after updating.

- The calendar shows other people a published article's public title, never the title of an edit that isn't out yet.
- When an article is saved at the very moment its scheduled day is moved, the person moving it is told that the newer version is now scheduled.
- Articles published before this version show only to people who can edit them or are assigned to them, until they are published or updated again.

## 0.2.1 - 2026-12-25

Security fixes. Run the plugin's waiting migration after updating.

- Dragging a scheduled article no longer puts live changes made after it was scheduled. It is refused, and the article has to be rescheduled in the editor.
- The brief, assignee and note count of a published article are no longer sent to people who can't edit it and aren't assigned to it.
- A private published article no longer shows on the calendar of people who can't open it.

## 0.2.0 - 2026-12-24

- Statuses of your own: make, rename, colour, reorder and delete them. They replace the four fixed stages.
- Drag a draft between statuses on the board, or choose one in its side panel or in the editor.
- A "Planner status" column in the content lists.
- A new permission, "Manage planner statuses", which editors hold.

## 0.1.0 - 2026-12-24

First version: calendar, board, My work, assignments with briefs, private notes, four editorial stages, an editor panel and two list columns.
