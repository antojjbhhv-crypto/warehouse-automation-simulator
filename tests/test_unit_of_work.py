from __future__ import annotations

import pytest

from warehouse_automation.persistence.unit_of_work import UnitOfWork


class FakeSession:
    def __init__(self) -> None:
        self.commits = 0
        self.rollbacks = 0
        self.closed = False
        self.fail_commit = False

    def commit(self) -> None:
        self.commits += 1
        if self.fail_commit:
            raise RuntimeError("commit failed")

    def rollback(self) -> None:
        self.rollbacks += 1

    def close(self) -> None:
        self.closed = True


def test_unit_of_work_commits_on_success() -> None:
    fake = FakeSession()

    with UnitOfWork(lambda: fake) as uow:
        assert uow.session is fake

    assert fake.commits == 1
    assert fake.rollbacks == 0
    assert fake.closed is True


def test_unit_of_work_rolls_back_on_exception() -> None:
    fake = FakeSession()

    with pytest.raises(ValueError, match="boom"):
        with UnitOfWork(lambda: fake):
            raise ValueError("boom")

    assert fake.commits == 0
    assert fake.rollbacks == 1
    assert fake.closed is True


def test_unit_of_work_rolls_back_when_commit_fails() -> None:
    fake = FakeSession()
    fake.fail_commit = True

    with pytest.raises(RuntimeError, match="commit failed"):
        with UnitOfWork(lambda: fake):
            pass

    assert fake.commits == 1
    assert fake.rollbacks == 1
    assert fake.closed is True


def test_unit_of_work_requires_enter() -> None:
    uow = UnitOfWork(lambda: FakeSession())

    with pytest.raises(RuntimeError, match="must be entered"):
        _ = uow.session