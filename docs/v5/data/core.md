# The tables every part of the strategic center stands on

Every row is of one company and is read through its scope. A row that concludes something from what not
everybody may see names in `needs` the permissions it takes, and whoever lacks one does not get it.

| What | Tables |
|---|---|
| Whether the center is on for a company, and whether its unattended work is paused | `strategy_companies` |
| What is known about a company, one row for each version; the database refuses a change of one | `strategy_profile_versions` |
| What a conclusion rests on, kept once as a fingerprint, and what rests on it | `strategy_evidence`, `strategy_evidence_links` |
| The weights a company approved for a score, and each score with every part it is made of | `strategy_score_models`, `strategy_scores` |
| Everybody outside a company, and what each is to it | `strategy_parties`, `strategy_party_roles` |
