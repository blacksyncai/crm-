"""Bridge between the CRM and HomeHarvest (blacksyncai/lead-finder-re).

Reads one JSON request on stdin and writes one JSON answer on stdout:
  {"mode": "address", "address": "123 Main St, Austin, TX 78701"}
  {"mode": "area", "location": "Austin, TX", "listing_type": "for_sale", "past_days": 30, "limit": 100}
  {"mode": "comps", "address": "123 Main St, Austin, TX 78701", "radius": 1, "past_days": 180, "limit": 20}
Errors are written as {"error": "..."} with a non-zero exit code. No secrets pass through here.
"""
import json
import math
import sys

FIELDS = [
    "property_id", "listing_id", "property_url", "status", "mls_status", "style", "full_street_line", "unit", "city", "state",
    "zip_code", "county", "fips_code", "latitude", "longitude", "beds", "full_baths", "half_baths", "sqft", "lot_sqft",
    "year_built", "list_price", "list_date", "pending_date", "sold_price", "last_sold_date", "last_sold_price",
    "assessed_value", "estimated_value", "days_on_mls", "last_status_change_date", "price_per_sqft", "hoa_fee",
    "tax", "tax_history", "agent_name", "broker_name", "primary_photo", "alt_photos", "text",
]
TYPES = {"for_sale", "for_rent", "sold", "pending", "off_market"}


def clean(value):
    if value is None:
        return None
    if isinstance(value, float) and (math.isnan(value) or math.isinf(value)):
        return None
    if hasattr(value, "isoformat"):
        return value.isoformat()[:10]
    if hasattr(value, "item"):
        return clean(value.item())
    if isinstance(value, (list, tuple)):
        return [clean(v) for v in value]
    if isinstance(value, dict):
        return {k: clean(v) for k, v in value.items()}
    try:
        import pandas as pd
        if pd.isna(value):
            return None
    except (TypeError, ValueError, ImportError):
        pass
    return value


def main():
    request = json.loads(sys.stdin.read() or "{}")
    from homeharvest import scrape_property

    if request.get("mode") == "address":
        address = str(request.get("address", ""))[:200]
        if len(address) < 5:
            raise ValueError("Address is too short.")
        frame = scrape_property(location=address, limit=1)
    elif request.get("mode") == "area":
        location = str(request.get("location", ""))[:120]
        listing_type = request.get("listing_type", "for_sale")
        if len(location) < 2 or listing_type not in TYPES:
            raise ValueError("Give a city, ZIP or address and a listing type.")
        options = dict(
            location=location,
            listing_type=listing_type,
            past_days=max(1, min(int(request.get("past_days") or 30), 365)),
            limit=max(1, min(int(request.get("limit") or 100), 300)),
        )
        if request.get("foreclosure") is True:
            options["foreclosure"] = True
        try:
            frame = scrape_property(**options)
        except TypeError as error:
            if "foreclosure" in str(error):
                raise ValueError("Foreclosure search needs a newer HomeHarvest on this server.") from None
            raise
    elif request.get("mode") == "comps":
        address = str(request.get("address", ""))[:200]
        if len(address) < 5:
            raise ValueError("Address is too short.")
        options = dict(
            location=address,
            radius=max(0.1, min(float(request.get("radius") or 1), 25)),
            listing_type="sold",
            past_days=max(30, min(int(request.get("past_days") or 180), 1095)),
            limit=max(1, min(int(request.get("limit") or 20), 100)),
        )
        # Land comps: only vacant land and farm sales.
        kinds = [k for k in (request.get("property_type") or []) if k in ("land", "farm")]
        if kinds:
            options["property_type"] = kinds
        try:
            frame = scrape_property(**options)
        except TypeError as error:
            if "property_type" in str(error):
                raise ValueError("Land comps need a newer HomeHarvest on this server.") from None
            raise
    else:
        raise ValueError("Unknown mode.")

    rows = []
    for record in frame.to_dict("records"):
        rows.append({field: clean(record.get(field)) for field in FIELDS})
    print(json.dumps({"rows": rows}))


if __name__ == "__main__":
    try:
        main()
    except Exception as error:  # Report, never print a traceback with local paths.
        print(json.dumps({"error": f"{type(error).__name__}: {str(error)[:300]}"}))
        sys.exit(1)
