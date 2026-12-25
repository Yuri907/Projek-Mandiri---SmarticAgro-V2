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
    altitude: Optional[float] = 0.0
    ec: Optional[float] = None
    air_temperature: Optional[float] = None
    air_humidity: Optional[float] = None

# ======================================================
# HELPER FUNCTIONS
# ======================================================
def filter_by_altitude(top_crops, altitude):
    if altitude_df is None:
        return top_crops
        
    filtered = []
    for item in top_crops:
        crop_name = item["crop"].lower()
        rule = altitude_df[altitude_df["crop"] == crop_name]
        
        if rule.empty:
            # Belum ada aturan altitude untuk tanaman ini: jangan dibuang
            filtered.append(item)
            continue
            
        min_alt = rule.iloc[0]["min_altitude"]
        max_alt = rule.iloc[0]["max_altitude"]
        
        if min_alt <= altitude <= max_alt:
            filtered.append(item)
            
    return filtered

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

        # If altitude > 0, check more candidates for filtering
        num_candidates = 15 if data.altitude > 0 else TOP_N
        top_indices = np.argsort(proba)[::-1][:num_candidates]
        
        top_crops = [
            {
                "crop": labels[idx],
                "probability": round(float(proba[idx]) * 100, 2)
            }
            for idx in top_indices
        ]

        if data.altitude > 0:
            altitude_filtered = filter_by_altitude(top_crops, data.altitude)
            final_crops = altitude_filtered[:TOP_N] if altitude_filtered else top_crops[:TOP_N]
        else:
            final_crops = top_crops[:TOP_N]

        # Sesuai panduan tim ML: skor = kecocokan relatif di antara 3 rekomendasi (total 100%).
        total = sum(item["probability"] for item in final_crops)
        if total > 0:
            final_crops = [
                {**item, "probability": round(item["probability"] / total * 100, 2)}
                for item in final_crops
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
