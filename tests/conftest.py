from __future__ import annotations

import os
from collections.abc import Generator

import pytest
from sqlalchemy import create_engine, text
from sqlalchemy.engine import Engine
from sqlalchemy.exc import OperationalError
from sqlalchemy.orm import Session, sessionmaker

TEST_DATABASE_URL_ENV = "WAREHOUSE_TEST_DATABASE_URL"


@pytest.fixture(scope="module")
def test_database_url() -> str:
    url = os.getenv(TEST_DATABASE_URL_ENV)
    if not url:
        pytest.skip(
            f"{TEST_DATABASE_URL_ENV} is not set; "
            "integration tests require a dedicated database"
        )
    return url


@pytest.fixture(scope="module")
def db_engine(test_database_url: str) -> Generator[Engine, None, None]:
    try:
        engine = create_engine(test_database_url, pool_pre_ping=True)
        with engine.connect() as connection:
            database_name = connection.execute(
                text("SELECT current_database()")
            ).scalar_one()
            if not database_name.endswith("_test"):
                pytest.fail(
                    "Integration tests require a dedicated test database, "
                    f"got: {database_name}"
                )
            has_schema = connection.execute(
                text("SELECT to_regclass('public.simulation_state')")
            ).scalar_one()
    except OperationalError as exc:
        pytest.skip(f"PostgreSQL is not available: {exc}")

    if has_schema is None:
        engine.dispose()
        pytest.skip("Run `alembic upgrade head` against the test database")

    yield engine
    engine.dispose()


@pytest.fixture(scope="module")
def test_session_factory(db_engine: Engine) -> sessionmaker[Session]:
    return sessionmaker(bind=db_engine, autoflush=False, expire_on_commit=False)


@pytest.fixture
def db_session(
    db_engine: Engine,
    clean_test_database: None,
) -> Generator[Session, None, None]:
    connection = db_engine.connect()
    transaction = connection.begin()
    session = Session(bind=connection, expire_on_commit=False)
    try:
        yield session
    finally:
        session.close()
        transaction.rollback()
        connection.close()


@pytest.fixture
def clean_test_database(db_engine: Engine) -> None:
    with db_engine.begin() as connection:
        connection.execute(
            text(
                "TRUNCATE TABLE sorting_operations, conveyor_events, "
                "warehouse_items, equipment_status RESTART IDENTITY"
            )
        )
        connection.execute(
            text("ALTER SEQUENCE warehouse_queue_sequence RESTART WITH 1")
        )
        connection.execute(
            text(
                "UPDATE simulation_state SET "
                "state = 'stopped', "
                "valid_zones = '[\"A\", \"B\", \"C\"]'::jsonb, "
                "max_queue_size = 5 "
                "WHERE id = 1"
            )
        )