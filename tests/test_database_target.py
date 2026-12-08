from __future__ import annotations

from pathlib import Path

import pytest
from alembic.config import Config
from alembic.script import ScriptDirectory
from sqlalchemy import text
from sqlalchemy.engine import Engine, make_url

from warehouse_automation.persistence.database import engine

pytestmark = pytest.mark.integration


def test_application_engine_targets_the_test_database(
    test_database_url: str,
) -> None:
    expected = make_url(test_database_url).database
    actual = make_url(str(engine.url)).database

    assert expected is not None
    assert expected.endswith("_test")
    assert actual == expected


def test_current_database_is_the_test_database(
    db_engine: Engine,
    test_database_url: str,
) -> None:
    expected = make_url(test_database_url).database

    with db_engine.connect() as connection:
        database_name = connection.execute(
            text("SELECT current_database()")
        ).scalar_one()

    assert database_name == expected
    assert database_name != "warehouse"


def test_migrations_are_applied_at_head(db_engine: Engine) -> None:
    config_path = Path(__file__).resolve().parents[1] / "alembic.ini"
    head = ScriptDirectory.from_config(Config(str(config_path))).get_current_head()

    with db_engine.connect() as connection:
        version = connection.execute(
            text("SELECT version_num FROM alembic_version")
        ).scalar_one()
        tables = connection.execute(
            text(
                "SELECT count(*) FROM information_schema.tables "
                "WHERE table_schema = 'public' AND table_name IN ("
                "'warehouse_items', 'sorting_operations', 'conveyor_events', "
                "'equipment_status', 'simulation_state')"
            )
        ).scalar_one()

    assert version == head
    assert tables == 5
