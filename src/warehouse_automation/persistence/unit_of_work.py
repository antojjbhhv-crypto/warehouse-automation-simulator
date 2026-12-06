"""Explicit transaction boundary for repository operations."""

from __future__ import annotations

from types import TracebackType

from sqlalchemy.orm import Session, sessionmaker

from warehouse_automation.persistence.database import SessionLocal


class UnitOfWork:
    """Open one session, commit on success and roll back on error."""

    def __init__(
        self,
        session_factory: sessionmaker[Session] | None = None,
    ) -> None:
        self._session_factory = (
            SessionLocal if session_factory is None else session_factory
        )
        self._session: Session | None = None

    @property
    def session(self) -> Session:
        """Return the active session or fail if the unit of work is not open."""
        if self._session is None:
            raise RuntimeError("UnitOfWork must be entered before use")
        return self._session

    def __enter__(self) -> UnitOfWork:
        if self._session is not None:
            raise RuntimeError("UnitOfWork is already active")
        self._session = self._session_factory()
        return self

    def __exit__(
        self,
        exc_type: type[BaseException] | None,
        exc: BaseException | None,
        tb: TracebackType | None,
    ) -> None:
        if self._session is None:
            return
        try:
            if exc_type is None:
                self._session.commit()
            else:
                self._session.rollback()
        except Exception:
            self._session.rollback()
            raise
        finally:
            self._session.close()
            self._session = None

    def commit(self) -> None:
        """Commit the current transaction explicitly."""
        self.session.commit()

    def rollback(self) -> None:
        """Roll back explicitly after a handled error."""
        self.session.rollback()
