# Taste

## Workflow & delivery

- Prefers fakes-first development: default dev and CI paths use fake providers/recorded fixtures; live external service calls (model APIs, secrets managers, staging) are opt-in and gated on credentials. Selected explicitly over "live services available now". Confidence: 0.6
- Prefers story-by-story incremental delivery: one story (or tight sibling group) per PR, CI green, Definition-of-Done evidence recorded, over big-bang multi-sprint passes. Selected explicitly over "big-bang phases". Confidence: 0.6

## Communication

- When asking for walkthroughs/blueprints/demos, wants the big picture first and then expanded step-by-step chronological detail (explicitly asked to "expand the blueprint steps details, so I can grasp the big picture and chronology flow"), not terse command lists — prefers narrative, sequenced explanations they can rehearse and present. Confidence: 0.55
