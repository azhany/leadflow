"""Dataset provenance and corpus loading (STORY-023 AC-01)."""

import hashlib

from leadflow_eval.dataset import dataset_info, last_user_message, load_active_faqs, load_cases


def test_dataset_info_hashes_committed_dataset():
    info = dataset_info()
    raw = open(info.path, "rb").read()  # noqa: SIM2001 - deliberate comparison
    assert info.sha256 == hashlib.sha256(raw).hexdigest()
    assert info.rows == len(load_cases())
    assert info.rows >= 60  # expansion target from the Sprint 4 plan
    assert "seri-bersih-demo-faq-v1" in info.faq_snapshots


def test_load_active_faqs_filters_draft_and_inactive():
    faqs = load_active_faqs()
    keys = {faq["faq_id"] for faq in faqs}
    # The deliberately out-of-coverage draft and the inactive entry never
    # enter the retrieval corpus.
    assert "internal-draft-example" not in keys
    assert "inactive-old-hours" not in keys
    assert "hours-saturday" in keys


def test_last_user_message_picks_latest_turn():
    case = {
        "conversation": [
            {"role": "user", "content": "first"},
            {"role": "assistant", "content": "reply"},
            {"role": "user", "content": "second"},
        ]
    }
    assert last_user_message(case) == "second"
