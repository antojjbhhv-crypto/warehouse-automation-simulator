"""Database engine, declarative base and session factory."""

from __future__ import annotations

import os
from collections.abc import Generator

from sqlalchemy import create_engine
from sqlalchemy.orm import DeclarativeBase, Session, sessionmaker

DEFAULT_DATABASE_URL = (
    "postgresql+psycopg://warehouse:warehouse_dev@127.0.0.1:5432/warehouse"
)


class Base(DeclarativeBase):
    """Base class for all persistence models."""


def get_database_url() -> str:
    """Return the database URL, allowing an environment override."""
    return os.getenv("DATABASE_URL", DEFAULT_DATABASE_URL)


engine = create_engine(get_database_url(), pool_pre_ping=True)
SessionLocal = sessionmaker(bind=engine, autoflush=False, expire_on_commit=False)


def get_session() -> Generator[Session, None, None]:
    """Yield one session per request or unit of work."""
    with SessionLocal() as session:
        yield session
