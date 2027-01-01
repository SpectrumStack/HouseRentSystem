# HouseRent Architecture Diagrams (ERD & DFD)

Practicum reference diagrams matching the live MySQL schema in `core/database.sql` and backend request flow.

## 1. Entity-Relationship Diagram (ERD)

```mermaid
erDiagram
    users ||--o{ listings : uploads
    users ||--o{ listing_images : adds
    users ||--o{ team_ups : organizes
    users ||--o{ team_up_requests : sends
    users ||--o{ status_reports : submits
    users ||--o{ point_transactions : earns
    users ||--o{ payout_requests : requests
    users ||--o{ saved_alerts : saves

    locations ||--o{ locations : parent_of
    locations ||--o{ listings : locates
    locations ||--o{ saved_alerts : watched_in

    listings ||--o{ listing_images : has_photos
    listings ||--o{ team_ups : hosts
    listings ||--o{ status_reports : tracks
    listings ||--o{ point_transactions : rewards

    team_ups ||--o{ team_up_requests : receives

    users {
        int id PK
        varchar name
        varchar email UK
        varchar phone
        varchar password_hash
        enum role
        int points_balance
        varchar mfs_number
    }

    locations {
        int id PK
        int parent_id FK
        enum level
        varchar name
    }

    listings {
        int id PK
        int user_id FK
        int country_id FK
        int division_id FK
        int city_id FK
        int area_id FK
        varchar title
        enum category
        int monthly_rent
        varchar landlord_phone
        varchar normalized_phone
        enum status
        int phone_views
        datetime marked_rented_at
        datetime last_seen_at
    }

    listing_images {
        int id PK
        int listing_id FK
        varchar image_path
        enum image_type
        int uploaded_by FK
    }

    team_ups {
        int id PK
        int listing_id FK
        int user_id FK
        tinyint slots_needed
        tinyint slots_filled
        int rent_per_person
        enum status
    }

    team_up_requests {
        int id PK
        int team_up_id FK
        int user_id FK
        varchar contact_phone
        enum status
    }

    status_reports {
        int id PK
        int listing_id FK
        int user_id FK
        enum report_type
        varchar note
        enum status
    }

    point_transactions {
        int id PK
        int user_id FK
        int listing_id FK
        int points
        varchar reason
    }

    payout_requests {
        int id PK
        int user_id FK
        int points_redeemed
        decimal amount_bdt
        enum mfs_provider
        varchar mfs_number
        enum status
    }

    saved_alerts {
        int id PK
        int user_id FK
        int location_id FK
        enum category
        int max_rent
    }
```

## 2. Data Flow Diagram (DFD Level 1)

```mermaid
flowchart LR
    Hunter["House Hunter / Tenant"]
    Scout["Contributor / Scout"]
    Admin["System Administrator"]
    OCR["OCR.space API (core/ocr.php)"]

    P1["Browse & Cascading Search (index.php)"]
    P2["Listing Details, WhatsApp & Team-Up (details.php)"]
    P3["To-Let Upload & Auto-Merge (post_tolet.php)"]
    P4["Points Wallet & Saved Alerts (wallet.php)"]
    P5["Moderation, Payouts & Locations (admin/)"]
    AJAX["AJAX API Router (core/ajax.php)"]

    DB[("MySQL Database (houserent)")]

    Hunter --> P1
    Hunter --> P2
    Scout --> P3
    Scout --> P4
    Admin --> P5

    P1 --> AJAX
    P2 --> AJAX
    P3 --> AJAX
    P4 --> AJAX

    AJAX --> OCR
    OCR --> AJAX

    P1 <--> DB
    P2 <--> DB
    P3 <--> DB
    P4 <--> DB
    P5 <--> DB
    AJAX <--> DB
```
