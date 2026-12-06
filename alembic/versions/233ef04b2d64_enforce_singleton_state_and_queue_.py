"""enforce singleton state and queue sequence

Revision ID: 233ef04b2d64
Revises: 4bdc0558312c
Create Date: 2026-12-06 12:46:06.684554

"""

from collections.abc import Sequence

import sqlalchemy as sa
from sqlalchemy.dialects import postgresql

from alembic import op

# revision identifiers, used by Alembic.
revision: str = "233ef04b2d64"
down_revision: str | Sequence[str] = "4bdc0558312c"
branch_labels: str | Sequence[str] | None = None
depends_on: str | Sequence[str] | None = None


def upgrade() -> None:
    """Upgrade schema."""
    op.execute(
        sa.text("CREATE SEQUENCE IF NOT EXISTS warehouse_queue_sequence START WITH 1")
    )
    op.execute(
        sa.text(
            "UPDATE warehouse_items SET queue_sequence = "
            "nextval('warehouse_queue_sequence') WHERE queue_sequence IS NULL"
        )
    )
    op.alter_column(
        "warehouse_items",
        "queue_sequence",
        existing_type=sa.BigInteger(),
        nullable=False,
        server_default=sa.text("nextval('warehouse_queue_sequence'::regclass)"),
    )
    op.create_check_constraint(
        "ck_simulation_state_singleton",
        "simulation_state",
        "id = 1",
    )
    op.alter_column(
        "simulation_state",
        "id",
        existing_type=sa.Integer(),
        server_default=sa.text("1"),
        existing_nullable=False,
    )
    op.alter_column(
        "simulation_state",
        "valid_zones",
        existing_type=postgresql.JSONB(astext_type=sa.Text()),
        server_default=sa.text("'[\"A\", \"B\", \"C\"]'::jsonb"),
        existing_nullable=False,
    )
    op.execute(
        sa.text(
            "INSERT INTO simulation_state (id, state, valid_zones, max_queue_size) "
            "VALUES (1, 'stopped', '[\"A\", \"B\", \"C\"]'::jsonb, 5) "
            "ON CONFLICT (id) DO NOTHING"
        )
    )


def downgrade() -> None:
    """Downgrade schema."""
    op.execute(sa.text("DELETE FROM simulation_state WHERE id = 1"))
    op.alter_column(
        "simulation_state",
        "valid_zones",
        existing_type=postgresql.JSONB(astext_type=sa.Text()),
        server_default=sa.text("'[\"A\", \"B\"]'::jsonb"),
        existing_nullable=False,
    )
    op.alter_column(
        "simulation_state",
        "id",
        existing_type=sa.Integer(),
        server_default=None,
        existing_nullable=False,
    )
    op.drop_constraint(
        "ck_simulation_state_singleton", "simulation_state", type_="check"
    )
    op.alter_column(
        "warehouse_items",
        "queue_sequence",
        existing_type=sa.BigInteger(),
        nullable=True,
        server_default=None,
    )
    op.execute(sa.text("DROP SEQUENCE IF EXISTS warehouse_queue_sequence"))