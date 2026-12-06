"""Command-line demo for the warehouse simulator."""

from warehouse_automation.domain.enums import ConveyorState
from warehouse_automation.domain.models import WarehouseItem
from warehouse_automation.simulator.engine import WarehouseSimulator


def main() -> None:
    simulator = WarehouseSimulator(max_queue_size=4)
    demo_items = [
        WarehouseItem("ITEM-001", "SKU-000001", "A"),
        WarehouseItem("ITEM-002", "SKU-000002", "B"),
        WarehouseItem("ITEM-003", "INVALID", "A"),
        WarehouseItem("ITEM-004", "SKU-000004", "UNKNOWN"),
    ]

    for item in demo_items:
        simulator.add_item(item)

    simulator.start()
    results = simulator.run_until_idle()

    print("WAREHOUSE AUTOMATION SIMULATOR")
    print("=" * 36)
    for item in results:
        print(
            f"{item.item_id}: barcode={item.barcode} -> "
            f"{item.assigned_zone} ({item.state.value})"
        )
    print("-" * 36)
    print(f"Processed items: {simulator.conveyor.processed_items}")
    print(f"Conveyor state: {ConveyorState(simulator.conveyor.state).value}")
    print(f"Events recorded: {len(simulator.events)}")
    print("\nEVENT LOG")
    for event in simulator.events:
        print(
            f"#{event.sequence:02d} tick={event.tick:02d} "
            f"{event.event_type.value}: {event.message}"
        )


if __name__ == "__main__":
    main()
