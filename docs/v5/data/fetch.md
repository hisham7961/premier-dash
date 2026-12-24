# Public pages, and what stood on them

These rows are public knowledge and belong to nobody. None says who asked for a page, for which company,
when first for whom, why, or in which words, and there is no column to write it in. Whoever follows a page
keeps that on a row of their own.

| What | Tables |
|---|---|
| A site: whether it may be read, how often, what its robots file says, and how it has answered | `research_hosts` |
| One public address, how it was last found, and since when it says what it says | `research_pages` |
| What a page said from one day on. The database refuses a change; only its words and its links leave it, after their time | `research_page_versions` |
| One fact of a version, with the short words it was read from, how it was read and what speaks against it. The database refuses a change | `research_observations` |
| One attempt at a site: when, with what result and what it took. Kept for 90 days | `research_visits` |

Three days are kept apart: when something happened or began to hold (`happened_on`), when the page says it
was published (`published_on`), and when it was seen here (`observed_at`).
