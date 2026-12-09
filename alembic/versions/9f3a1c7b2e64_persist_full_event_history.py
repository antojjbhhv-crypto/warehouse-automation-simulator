"""persist full event history

Revision ID: 9f3a1c7b2e64
Revises: 233ef04b2d64
Create Date: 2026-12-09 00:00:00.000000

Existing events are numbered deterministically by occurred_at and id. Their
tick is unknown, so it is set to 0. New events receive sequence and tick from
the simulator.
"""

from collections.abc import Sequence

import sqlalchemy as sa
from sqlalchemy.dialects import postgresql

from alembic import op

# revision identifiers, used by Alembic.
revision: str = "9f3a1c7b2e64"
down_revision: str | Sequence[str] | None = "233ef04b2d64"
branch_labels: str | Sequence[str] | None = None
depends_on: str | Sequence[str] | None = None


def upgrade() -> None:
    """Upgrade schema."""
    op.add_column(
        "conveyor_events",
        sa.Column("sequence", sa.BigInteger(), nullable=True),
    )
    op.add_column(
        "conveyor_events",
        sa.Column("tick", sa.BigInteger(), nullable=True),
    )
    op.add_column(
        "conveyor_events",
        sa.Column("item_id", sa.String(length=64), nullable=True),
    )
    op.add_column(
        "conveyor_events",
        sa.Column(
            "details",
            postgresql.JSONB(astext_type=sa.Text()),
            nullable=True,
        ),
    )
    op.add_column(
        "simulation_state",
        sa.Column("tick", sa.BigInteger(), nullable=True),
    )

    op.execute(
        sa.text(
            """
            WITH ordered AS (
                SELECT
                    id,
                    row_number() OVER (ORDER BY occurred_at ASC, id ASC) AS seq
                FROM conveyor_events
            )
            UPDATE conveyor_events AS event
            SET sequence = ordered.seq,
                tick = 0,
                details = '{}'::jsonb
            FROM ordered
            WHERE event.id = ordered.id
            """
        )
    )
    op.execute(
        sa.text("UPDATE conveyor_events SET tick = 0 WHERE tick IS NULL")
    )
    op.execute(
        sa.text(
            "UPDATE conveyor_events SET details = '{}'::jsonb "
            "WHERE details IS NULL"
        )
    )
    op.execute(
        sa.text("UPDATE simulation_state SET tick = 0 WHERE tick IS NULL")
    )

    op.alter_column(
        "conveyor_events",
        "sequence",
        existing_type=sa.BigInteger(),
        nullable=False,
    )
    op.alter_column(
        "conveyor_events",
        "tick",
        existing_type=sa.BigInteger(),
        nullable=False,
        server_default=sa.text("0"),
    )
    op.alter_column(
        "conveyor_events",
        "details",
        existing_type=postgresql.JSONB(astext_type=sa.Text()),
        nullable=False,
        server_default=sa.text("'{}'::jsonb"),
    )
    op.alter_column(
        "simulation_state",
        "tick",
        existing_type=sa.BigInteger(),
        nullable=False,
        server_default=sa.text("0"),
    )

    op.create_index(
        "ix_conveyor_events_sequence",
        "conveyor_events",
        ["sequence"],
        unique=True,
    )
    op.create_index(
        "ix_conveyor_events_item_id",
        "conveyor_events",
        ["item_id"],
        unique=False,
    )
    op.create_check_constraint(
        "ck_conveyor_events_sequence_positive",
        "conveyor_events",
        "sequence > 0",
    )
    op.create_check_constraint(
        "ck_conveyor_events_tick_nonnegative",
        "conveyor_events",
        "tick >= 0",
    )


def downgrade() -> None:
    """Downgrade schema.

    The downgrade intentionally drops the event fields added by this revision.
    """
    op.drop_constraint(
        "ck_conveyor_events_tick_nonnegative",
        "conveyor_events",
        type_="check",
    )
    op.drop_constraint(
        "ck_conveyor_events_sequence_positive",
        "conveyor_events",
        type_="check",
    )
    op.drop_index("ix_conveyor_events_item_id", table_name="conveyor_events")
    op.drop_index("ix_conveyor_events_sequence", table_name="conveyor_events")
    op.drop_column("conveyor_events", "details")
    op.drop_column("conveyor_events", "item_id")
    op.drop_column("conveyor_events", "tick")
    op.drop_column("conveyor_events", "sequence")
    op.drop_column("simulation_state", "tick")
