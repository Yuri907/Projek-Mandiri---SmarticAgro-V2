const express = require('express');
const router = express.Router();
const controller = require('../controllers/sensor.controller');
const landController = require('../controllers/land.controller');
const verifyToken = require('../middleware/auth.middleware');

router.get('/sensor/latest', controller.getLatestData);
router.post('/sensor/request', verifyToken, controller.requestSensorSample);
router.get('/sensor/history', verifyToken, controller.getAccountHistory);
router.post('/sensor/history', verifyToken, controller.saveAccountReading);
router.post('/sensor/save', verifyToken, controller.saveLatestData);
router.get('/lands', verifyToken, landController.list);
router.post('/lands', verifyToken, landController.create);
router.get('/health', controller.getHealth);

module.exports = router;
