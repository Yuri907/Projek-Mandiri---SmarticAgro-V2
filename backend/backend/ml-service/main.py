from fastapi import FastAPI, HTTPException
from pydantic import BaseModel, Field
from typing import Optional
from sklearn.ensemble import RandomForestClassifier
from sklearn.preprocessing import StandardScaler
import joblib
import numpy as np
import pandas as pd
import os
import warnings

warnings.filterwarnings("ignore")

app = FastAPI(title="SmartICAgro ML Service")

# ======================================================
# GLOBAL VARIABLES FOR MODEL
# ======================================================
model = None
scaler = None
labels = None
model_features = []   # nama fitur asli di model (urutan kolom saat dilatih)
feature_columns = []  # nama field request untuk tiap fitur model
altitude_df = None
TOP_N = 3  # jumlah rekomendasi yang dikirim ke aplikasi

# Nama fitur di model_tanaman.joblib -> nama field yang dikirim aplikasi/backend
FEATURE_ALIASES = {
    "soil_temperature": "temperature",
    "soil_moisture": "humidity",
    "soil_ec": "ec",
    "soil_ph": "pH",
    "nitrogen": "N",
    "phosphorus": "P",
    "potassium": "K",
    "air_temperature": "air_temperature",
    "air_humidity": "air_humidity",
}

# ======================================================
# STARTUP EVENT TO LOAD MODEL ONCE
# ======================================================
@app.on_event("startup")
async def startup_event():
    global model, scaler, labels, altitude_df, feature_columns, model_features
    
    BASE_DIR = os.path.dirname(__file__)
    MODEL_PATH = os.path.join(BASE_DIR, "models", "model_tanaman.joblib")
    ALTITUDE_RULE_PATH = os.path.join(BASE_DIR, "data", "crop_altitude_rules.csv")
    
    print(f"[STARTUP] Loading ML model from {MODEL_PATH}")
    try:
        model_bundle = joblib.load(MODEL_PATH)
        model = model_bundle["model"]
        scaler = model_bundle["scaler"]
        # Model baru menyimpan label asli di label_encoder (classes_ model = angka 0..n).
        encoder = model_bundle.get("label_encoder")
        classes = encoder.classes_ if encoder is not None else model.classes_
        labels = [str(c) for c in classes]
        model_features = list(model_bundle["features"])
        feature_columns = [FEATURE_ALIASES[name] for name in model_features]
        print("[STARTUP] Model loaded successfully")
    except Exception as e:
        print(f"[ERROR] Model load failed: {str(e)}")
        # In a real microservice, you might want to raise an exception here
        # so the container fails to start, but we'll let it run and fail on prediction.
        
    print(f"[STARTUP] Loading altitude rules from {ALTITUDE_RULE_PATH}")
    try:
        altitude_df = pd.read_csv(ALTITUDE_RULE_PATH)
        altitude_df["crop"] = altitude_df["crop"].str.lower()
        print("[STARTUP] Altitude rules loaded successfully")
    except Exception as e:
        print(f"[ERROR] Altitude rule load failed: {str(e)}")


# ======================================================
# SCHEMAS
# ======================================================
class PredictRequest(BaseModel):
    N: float
    P: float
    K: float
    temperature: float
    humidity: float
    pH: Optional[float] = None
    ph: Optional[float] = None
    altitude: Optional[float] = None
    ec: Optional[float] = None
    air_temperature: Optional[float] = None
    air_humidity: Optional[float] = None

# ======================================================
# HELPER FUNCTIONS
# ======================================================
def altitude_weight(crop, altitude):
    """Bobot kecocokan ketinggian (flowchart langkah 10-11).
    1 jika altitude di dalam rentang tanaman, turun linear di luar rentang
    sejauh altitude_tolerance, minimal 0.1. Tanpa altitude/aturan: 1."""
    if altitude_df is None or altitude is None or altitude != altitude:
        return 1.0
    rule = altitude_df[altitude_df["crop"] == crop.strip().lower()]
    if rule.empty:
        return 1.0
    lo = float(rule.iloc[0]["min_altitude"])
    hi = float(rule.iloc[0]["max_altitude"])
    tol = float(rule.iloc[0]["altitude_tolerance"])
    jarak = max(lo - altitude, altitude - hi, 0.0)
    return max(0.1, 1.0 - jarak / tol)

# ======================================================
# ROUTES
# ======================================================
@app.get("/health")
def health_check():
    return {"status": "healthy", "model_loaded": model is not None}

@app.post("/predict")
async def predict_crop(data: PredictRequest):
    if model is None or scaler is None:
        raise HTTPException(status_code=503, detail="ML model is not loaded or unavailable")
        
    try:
        # Handle case-insensitivity for pH
        ph_val = data.pH if data.pH is not None else data.ph
        if ph_val is None:
            ph_val = 0.0
            
        input_values = {
            "N": data.N, "P": data.P, "K": data.K,
            "temperature": data.temperature, "humidity": data.humidity,
            "pH": ph_val, "ec": data.ec,
            "air_temperature": data.air_temperature, "air_humidity": data.air_humidity,
        }
        missing = [column for column in feature_columns if input_values.get(column) is None]
        if missing:
            raise HTTPException(status_code=422, detail=f"Parameter wajib untuk model ini: {', '.join(missing)}")
        values = [float(input_values[column]) for column in feature_columns]

        # Sensor gagal baca: >= 3 nilai 0, atau suhu/kelembapan tanah <= 0.
        zeros = sum(1 for v in values if v == 0)
        if zeros >= 3 or data.temperature <= 0 or data.humidity <= 0:
            raise HTTPException(status_code=422, detail="Data sensor tidak valid (sensor gagal baca). Silakan ukur ulang.")

        features = pd.DataFrame([values], columns=model_features)
        features_scaled = pd.DataFrame(scaler.transform(features), columns=model_features)

        proba = model.predict_proba(features_scaled)[0]

        # Flowchart langkah 10-14: bobot altitude dikalikan ke skor SEMUA
        # tanaman (tidak ada yang dibuang), lalu diurutkan dan diambil top 3.
        # Altitude tidak masuk ke model.
        scored = sorted(
            (
                (labels[idx], float(proba[idx]) * altitude_weight(labels[idx], data.altitude))
                for idx in range(len(proba))
            ),
            key=lambda item: -item[1],
        )[:TOP_N]

        # Persentase dihitung ulang supaya total top 3 = 100%.
        total = sum(score for _, score in scored) or 1.0
        final_crops = [
            {"crop": crop, "probability": round(score / total * 100, 2)}
            for crop, score in scored
        ]

        return {
            "status": "success",
            "data": {
                "altitude": data.altitude,
                "prediction": final_crops[0]["crop"] if final_crops else None,
                "confidence": final_crops[0]["probability"] if final_crops else 0,
                "top_crops": final_crops
            }
        }
    except HTTPException:
        raise
    except Exception as e:
        raise HTTPException(status_code=500, detail=str(e))

if __name__ == "__main__":
    import uvicorn
    uvicorn.run("main:app", host="0.0.0.0", port=8000, reload=True)
