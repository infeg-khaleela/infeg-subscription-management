"""Churn scoring. Usage: python churn.py subscriptions.csv activity.csv YYYY-MM-DD
Prints JSON: {method, auc, n_train, scores:[{id, risk, reasons}]}"""
import sys, json
import pandas as pd

subs = pd.read_csv(sys.argv[1])
act = pd.read_csv(sys.argv[2])
# Columns can be empty (e.g. trials have no period_end yet), so convert explicitly
for df, cols in ((subs, ["created_at", "period_end"]), (act, ["date"])):
    for c in cols:
        df[c] = pd.to_datetime(df[c], errors="coerce")
act["subscription_id"] = pd.to_numeric(act["subscription_id"], errors="coerce")
today = pd.Timestamp(sys.argv[3]).normalize()
DAY = pd.Timedelta(days=1)

def window(start, end, col):
    """Sum of `col` for activity in (today-end days, today-start days]."""
    m = (act.date > today - end * DAY) & (act.date <= today - start * DAY)
    return act[m].groupby("subscription_id")[col].sum()

f = subs.set_index("id")
f["tenure_days"] = (today - f.created_at).dt.days.clip(lower=0)
last_seen = act.groupby("subscription_id").date.max().reindex(f.index)
f["days_since_active"] = (today - last_seen).dt.days
f["days_since_active"] = f["days_since_active"].fillna(f["tenure_days"])  # never active = whole tenure
f["sessions_30d"] = window(0, 30, "sessions")
f["minutes_30d"] = window(0, 30, "minutes")
f["sessions_last14"] = window(0, 14, "sessions")
f["sessions_prev14"] = window(14, 28, "sessions")
f["active_days_30"] = act[act.date > today - 30 * DAY].groupby("subscription_id").date.nunique()
num = ["sessions_30d", "minutes_30d", "sessions_last14", "sessions_prev14", "active_days_30"]
f[num] = f[num].fillna(0)
f["trend"] = (f.sessions_last14 - f.sessions_prev14) / (f.sessions_prev14 + 1)
f["days_to_end"] = (f.period_end - today).dt.days
overdue = (today - f.period_end).dt.days
# Label comes from billing status, NOT from activity, so activity features don't leak the answer.
f["churned"] = (f.status.isin(["inactive", "cancelled"]) | (overdue > 30)).astype(int)

FEATURES = ["tenure_days", "days_since_active", "sessions_30d", "minutes_30d", "active_days_30",
            "trend", "plan_amount", "plan_months", "paid_count"]
live = f[f.churned == 0]

def rules(d):
    recency = (d.days_since_active / 30).clip(0, 1)
    drop = (-d.trend).clip(0, 1)
    low = (1 - d.sessions_30d / 10).clip(0, 1)
    ending = ((7 - d.days_to_end) / 14).clip(0, 1).fillna(0)
    return (0.45 * recency + 0.25 * drop + 0.20 * low + 0.10 * ending).clip(0, 1)

risk, method, auc = rules(live), "rules", None
try:
    from sklearn.ensemble import RandomForestClassifier
    from sklearn.metrics import roc_auc_score
    from sklearn.model_selection import StratifiedKFold, cross_val_predict
    pos = int(f.churned.sum()); neg = len(f) - pos
    if min(pos, neg) >= 8:
        model = RandomForestClassifier(n_estimators=200, min_samples_leaf=2, class_weight="balanced", random_state=42)
        cv = StratifiedKFold(n_splits=min(5, pos, neg), shuffle=True, random_state=42)
        # out-of-fold probabilities: every user is scored by a model that never saw them
        oof = pd.Series(cross_val_predict(model, f[FEATURES], f.churned, cv=cv, method="predict_proba")[:, 1], index=f.index)
        auc, method, risk = round(float(roc_auc_score(f.churned, oof)), 3), "random_forest", oof[live.index]
except ImportError:
    pass

def reasons(r):
    out = []
    if r.days_since_active >= 14: out.append(f"No activity for {int(r.days_since_active)} days")
    if r.trend <= -0.3: out.append(f"Usage down {int(-r.trend * 100)}% vs the previous 2 weeks")
    if r.sessions_30d <= 2: out.append(f"Only {int(r.sessions_30d)} session(s) in 30 days")
    if pd.notna(r.days_to_end) and r.days_to_end <= 7: out.append(f"Plan ends in {int(r.days_to_end)} days" if r.days_to_end >= 0 else "Plan has expired")
    return out or ["No warning signs"]

scores = [{"id": int(i), "risk": round(float(risk[i]), 3), "reasons": reasons(live.loc[i])} for i in live.index]
print(json.dumps({"method": method, "auc": auc, "n_train": int(len(f)), "scores": scores}))
