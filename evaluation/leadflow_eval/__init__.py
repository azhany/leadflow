"""Leadflow evaluation library.

Offline, deterministic evaluation of routing and retrieval quality over
versioned synthetic datasets. Fixture mode never requires a live provider;
live mode is opt-in, rate-limited and synthetic-only (see leadflow_eval.live).
"""

__all__ = ["dataset", "metrics", "report", "router"]
