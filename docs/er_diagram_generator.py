import subprocess, sys
E = {
 "USER": [("user_id","PK","INT"),("username","UK","VARCHAR(40)"),("password_hash","","VARCHAR(255) bcrypt"),("email","UK","VARCHAR(120)"),("name","","VARCHAR(120)"),("phone","","VARCHAR(20)"),("nif","UK","CHAR(9)"),("role","","ENUM(client, courier, staff, admin)"),("account_status","","ENUM(pending, approved, rejected)"),("validated_by","FK","INT → USER"),("validated_at","","DATETIME"),("created_at","","DATETIME")],
 "VEHICLE_TYPE": [("type_id","PK","TINYINT"),("type_name","UK","VARCHAR(20)  Bike|Moto|Van|Truck"),("description","","VARCHAR(255)"),("max_weight_kg","","DECIMAL(8,2)"),("max_volume_m3","","DECIMAL(6,3)")],
 "VEHICLE": [("vehicle_id","PK","INT"),("courier_id","FK","INT → USER"),("type_id","FK","TINYINT → VEHICLE_TYPE"),("license_plate","UK","VARCHAR(10)"),("model","","VARCHAR(80)"),("insurance_expiry_date","","DATE"),("inspection_expiry_date","","DATE"),("insurance_doc","","VARCHAR(255) file"),("inspection_doc","","VARCHAR(255) file"),("approval_status","","ENUM(pending, approved, rejected)"),("approved_by","FK","INT → USER"),("approved_at","","DATETIME"),("docs_updated_at","","DATETIME"),("created_at","","DATETIME")],
 "PRODUCT": [("product_id","PK","INT"),("client_id","FK","INT → USER"),("description","","VARCHAR(255)"),("category","","VARCHAR(40)"),("weight_kg","","DECIMAL(8,2)"),("volume_m3","","DECIMAL(8,4)"),("created_at","","DATETIME")],
 "PRICING_CONFIG": [("pricing_id","PK","INT"),("fee_base","","DECIMAL(6,2)"),("rate_km","","DECIMAL(6,2)"),("rate_kg","","DECIMAL(6,2)"),("volumetric_factor","","SMALLINT (200)"),("set_by","FK","INT → USER"),("created_at","","DATETIME")],
 "ORDER": [("order_id","PK","INT"),("client_id","FK","INT → USER"),("route_id","FK","INT → ROUTE (nullable)"),("pricing_id","FK","INT → PRICING_CONFIG"),("origin_lat / origin_long","","DECIMAL(9,6)"),("dest_lat / dest_long","","DECIMAL(9,6)"),("distance_km","","DECIMAL(7,2) OSRM"),("total_weight_kg","","DECIMAL(8,2) declared"),("total_volume_m3","","DECIMAL(8,4)"),("actual_weight_kg","","DECIMAL(8,2) WP4"),("price_eur","","DECIMAL(8,2)"),("rto_fee_eur","","DECIMAL(8,2) WP4"),("status","","ENUM(awaiting_payment, pending, initiated, in_progress, rto_hold, completed, returned, cancelled)"),("attempt","","TINYINT"),("delivery_code","","CHAR(6) WP5"),("code_generated_at","","DATETIME"),("created_at","","DATETIME"),("completed_at","","DATETIME")],
 "ORDER_PRODUCT": [("order_id","PK, FK","INT → ORDER"),("product_id","PK, FK","INT → PRODUCT"),("quantity","","TINYINT 1..99")],
 "ROUTE": [("route_id","PK","INT"),("courier_id","FK","INT → USER"),("vehicle_id","FK","INT → VEHICLE"),("status","","ENUM(initiated, in_progress, completed, cancelled)"),("distance_km","","DECIMAL(7,2)"),("started_at","","DATETIME"),("completed_at","","DATETIME"),("created_at","","DATETIME")],
 "PROOF_OF_DELIVERY": [("pod_id","PK","INT"),("order_id","FK, UK","INT → ORDER"),("pod_type","","ENUM(signature, photo)"),("file_path","","VARCHAR(255)"),("recipient_name","","VARCHAR(120)"),("code_verified","","BOOLEAN WP5"),("submitted_by","FK","INT → USER"),("submitted_at","","DATETIME")],
 "ORDER_STATUS_HISTORY": [("history_id","PK","INT"),("order_id","FK","INT → ORDER"),("changed_by","FK","INT → USER"),("old_status","","ENUM(...)"),("new_status","","ENUM(...)"),("note","","VARCHAR(255)"),("changed_at","","DATETIME")],
 "VEHICLE_ALERT": [("alert_id","PK","INT"),("vehicle_id","FK","INT → VEHICLE"),("alert_type","","ENUM(doc_updated, insurance_expired, inspection_expired, expiring_soon)"),("message","","VARCHAR(255)"),("resolved_by","FK","INT → USER"),("created_at","","DATETIME"),("resolved_at","","DATETIME")],
 "PAYMENT": [("payment_id","PK","INT"),("order_id","FK","INT → ORDER"),("payment_type","","ENUM(order, rto_fee)"),("amount_eur","","DECIMAL(8,2)"),("currency","","CHAR(3)"),("gateway_payment_id","UK","VARCHAR(64) MockGateway"),("payment_url","","VARCHAR(255)"),("status","","ENUM(pending, paid, failed)"),("created_at","","DATETIME"),("paid_at","","DATETIME")],
 "DISPATCH_OFFER": [("offer_id","PK","INT"),("order_id","FK","INT → ORDER"),("courier_id","FK","INT → USER"),("distance_km","","DECIMAL(7,2)"),("status","","ENUM(offered, accepted, declined, expired)"),("offered_at","","DATETIME"),("expires_at","","DATETIME (+60 s)"),("responded_at","","DATETIME")],
}
GREEN="#2e7d4f"
def node(name, cols):
    rows = [f'<TR><TD COLSPAN="3" BGCOLOR="{GREEN}" ALIGN="CENTER"><FONT COLOR="white" POINT-SIZE="15"><B>{name}</B></FONT></TD></TR>']
    for i,(c,k,t) in enumerate(cols):
        bg = "#ffffff" if i%2==0 else "#f3f5f4"
        cname = f"<B><U>{c}</U></B>" if "PK" in k else (f"<I>{c}</I>" if "FK" in k else c)
        kc = "#b8860b" if "PK" in k else ("#1f5fa8" if "FK" in k else "#666666")
        t = t.replace("&","&amp;").replace("<","&lt;").replace(">","&gt;")
        rows.append(f'<TR><TD ALIGN="LEFT" BGCOLOR="{bg}">{(f'<FONT COLOR="{kc}"><B>{k}</B></FONT>' if k else " ")}</TD><TD ALIGN="LEFT" BGCOLOR="{bg}">{cname}</TD><TD ALIGN="LEFT" BGCOLOR="{bg}"><FONT COLOR="#555555" POINT-SIZE="10">{t}</FONT></TD></TR>')
    return f'"{name}" [label=<<TABLE BORDER="1" CELLBORDER="0" CELLSPACING="0" CELLPADDING="5" COLOR="#2b2b2b">{"".join(rows)}</TABLE>>];'
# (a, b, tail(at a), head(at b), label)
ONE="teetee"; ZONE="teeodot"; MANY="crowodot"; OMANY="crowtee"
R = [
 ("USER","PRODUCT",ONE,MANY,"registers\n(client)"),
 ("USER","ORDER",ONE,MANY,"places\n(client)"),
 ("USER","VEHICLE",ONE,MANY,"owns\n(courier)"),
 ("USER","VEHICLE",ZONE,MANY,"approves\n(staff)"),
 ("USER","ROUTE",ONE,MANY,"executes\n(courier)"),
 ("USER","PRICING_CONFIG",ZONE,MANY,"sets\n(admin)"),
 ("PRICING_CONFIG","ORDER",ONE,MANY,"prices"),
 ("VEHICLE_TYPE","VEHICLE",ONE,MANY,"classifies\n(capacity)"),
 ("VEHICLE","ROUTE",ONE,MANY,"is used in"),
 ("ROUTE","ORDER",ZONE,OMANY,"groups\n(pooling, WP2)"),
 ("ORDER","ORDER_PRODUCT",ONE,OMANY,"contains"),
 ("PRODUCT","ORDER_PRODUCT",ONE,MANY,"is included in"),
 ("ORDER","PROOF_OF_DELIVERY",ONE,ZONE,"is confirmed by\n(e-POD)"),
 ("ORDER","ORDER_STATUS_HISTORY",ONE,OMANY,"logs"),
 ("USER","ORDER_STATUS_HISTORY",ZONE,MANY,"changes"),
 ("ORDER","PAYMENT",ONE,MANY,"is paid by\n(WP1, WP4)"),
 ("ORDER","DISPATCH_OFFER",ONE,MANY,"is offered in\n(WP3)"),
 ("USER","DISPATCH_OFFER",ONE,MANY,"receives\n(courier)"),
 ("VEHICLE","VEHICLE_ALERT",ONE,MANY,"raises"),
 ("USER","VEHICLE_ALERT",ZONE,MANY,"resolves\n(staff)"),
]
out = ['digraph ER {','graph [rankdir=TB, splines=spline, nodesep=0.9, ranksep=1.1, pad=0.6, bgcolor="white", fontname="Helvetica", labelloc=t, fontsize=26, label=<<B>Courier Management System (CMS) — ER Model (Sprint 2)</B><BR/><FONT POINT-SIZE="15" COLOR="#555555">EIS 2026/27 · Group G04 · MEEC · Crow\'s-foot notation (PK = primary key, FK = foreign key, UK = unique)</FONT><BR/> >];',
       'node [shape=plain, fontname="Helvetica", fontsize=12];',
       'edge [dir=both, color="#2b2b2b", penwidth=1.4, fontname="Helvetica", fontsize=11, fontcolor="#2e7d4f", arrowsize=1.1];']
for n,c in E.items(): out.append(node(n,c))
out.append('{rank=same; "VEHICLE_TYPE"; "USER";}')
out.append('{rank=same; "VEHICLE"; "PRODUCT";}')
out.append('{rank=same; "ROUTE"; "VEHICLE_ALERT"; "PRICING_CONFIG";}')
out.append('{rank=same; "ORDER_PRODUCT"; "PROOF_OF_DELIVERY"; "ORDER_STATUS_HISTORY"; "PAYMENT"; "DISPATCH_OFFER";}')
for a,b,t,h,l in R:
    out.append(f'"{a}" -> "{b}" [arrowtail={t}, arrowhead={h}, label=" {l} "];')
# self relationship
out.append('"USER":ne -> "USER":se [arrowtail=teeodot, arrowhead=crowodot, label=" validates\\n(staff → courier,\\nadmin → staff) "];')
out.append('}')
dot = "\n".join(out)
open(sys.argv[1]+".dot","w").write(dot)
for fmt in ["png","svg"]:
    args=["dot",f"-T{fmt}",sys.argv[1]+".dot","-o",sys.argv[1]+"."+fmt]
    if fmt=="png": args.insert(1,"-Gdpi=220")
    subprocess.run(args,check=True)
