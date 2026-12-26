# Editorial Planner

Plan your site's articles as a team, inside Teme. Editorial Planner gives editors and writers a calendar, a board, assignments, private notes, and statuses you name yourself.

![A month in the planner's calendar, with published, scheduled and planned articles](art/calendar.png)

## Features

- **Calendar.** See a month of published, scheduled and planned articles, and drag one to another day.
- **Board.** See unpublished articles by status, and drag a draft from one status to the next.
- **Your own statuses.** Make, rename, colour, reorder and delete up to 20. It starts with Pitch, Assigned, In progress and Ready to edit.
- **My work.** See what is assigned to you, the soonest first.
- **Assignments and briefs.** Say who is on an article, when it is planned for and what it should cover.
- **Private notes.** Discuss an article with your team. Readers never see the notes.
- **Notices.** People are told by email or in their Teme inbox, as they choose, when an article is assigned to them or someone leaves a note on theirs.
- **In the editor and the lists.** An Editorial Planner panel in the editor, and "Planner status", "Assigned to" and "Planned for" columns in the content lists.

## Requirements

- Teme 1.24 or later
- Your site's queue worker running, which the editor panel needs to save

## Install

1. In your site's admin, open **Plugins › Add plugin**.
2. Find **Editorial Planner** in the directory and install it.
3. When it shows as installed, enable it and agree to what it asks for.

To install from Git instead, use the address `https://github.com/Krafty-Sprouts-Media-LLC/editorial-planner`, the package `krafty-sprouts/editorial-planner` and the version `^0.2`.

## Usage

Open **Editorial Planner** in the **Content** menu.

### Plan an article

Select an article on the calendar or the board to open its plan. Choose its status, who is on it and the day it is planned for, write a brief, and press **Save plan**.

### Move an article to another day

| You drag | What happens |
|---|---|
| A draft, or an article in review | It is planned for that day. It never goes live by itself |
| A scheduled article | It is rescheduled for that day, at the same time of day |
| A published article | It can't be moved |

A scheduled article can't be dragged if it was edited after it was scheduled, or was scheduled before Editorial Planner was enabled. Reschedule it in the article instead, so that changes nobody approved don't go live.

### Set up your statuses

Open **Planner statuses** under **Settings**. When you delete a status that articles are using, you choose which status they move to, or put them back to plain Draft.

### Show the columns

In a content list, open **Columns** and turn on "Planner status", "Assigned to" or "Planned for". Each person chooses their own.

## Who can do what

| Person | What they can do |
|---|---|
| Editors and administrators | Everything here, including managing the statuses |
| Authors and contributors | Use the planner, and plan the articles Teme lets them edit |
| Someone assigned to an article they can't edit | See its plan and leave notes, but not open the article |

On a published article, only people who can edit it or are assigned to it see its plan and notes. The same goes for whether a private article shows on the calendar at all.

## What it can access

| It asks to | Why |
|---|---|
| Run its own code in the admin | To draw the calendar, the board and the statuses page |
| Read your content, including drafts | To show each article's title, status and dates |
| Change your content | To reschedule an article you drag. It never changes the text |
| Read the names of your writers | To show who is on an article |
| Send notices | To tell people about assignments and notes |
| Run background jobs | To save from the editor panel |

It connects to nothing outside your site. When you export a person's data in Teme, the notes they wrote are included. When you erase it, their notes and assignments go too.

## Limits

- Teme itself still treats every one of these statuses as a draft, so its own Posts list and status menu say "Draft".
- Sending for review and scheduling are done in the article, not by dragging on the board.
- Articles published before Editorial Planner was enabled aren't on the calendar.
- If someone saves a scheduled article at the very moment you drag it, the newer version is scheduled. You are told, so you can check it. Closing that gap needs [a change in Teme](https://github.com/temecms/teme/issues/1760).
- The planner shows up to 600 drafts and articles in review, and 600 scheduled ones. It says so when some are left out.

What is planned next is in the [issues](https://github.com/Krafty-Sprouts-Media-LLC/editorial-planner/issues).

## Support

Report a problem or ask for a feature in the plugin's [issues](https://github.com/Krafty-Sprouts-Media-LLC/editorial-planner/issues). Report a security problem [privately](https://github.com/Krafty-Sprouts-Media-LLC/editorial-planner/security), never in an issue.

## Licence

GPL-2.0-or-later. See [LICENSE](LICENSE).
