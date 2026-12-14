-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 13, 2026 at 11:58 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `ai_classroom`
--

-- --------------------------------------------------------

--
-- Table structure for table `analysis_jobs`
--

CREATE TABLE `analysis_jobs` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `remote_job_id` varchar(36) DEFAULT NULL,
  `correlation_id` varchar(36) DEFAULT NULL,
  `exam_session_id` bigint(20) UNSIGNED NOT NULL,
  `source_type` enum('recorded_video','live_stream','webcam','test_source') NOT NULL,
  `video_asset_id` bigint(20) UNSIGNED DEFAULT NULL,
  `camera_source_id` bigint(20) UNSIGNED DEFAULT NULL,
  `model_version_id` bigint(20) UNSIGNED NOT NULL,
  `status` enum('pending','queued','processing','paused','cancelled','failed','completed') NOT NULL DEFAULT 'pending',
  `remote_status` varchar(20) DEFAULT NULL,
  `submission_status` varchar(20) DEFAULT NULL,
  `submission_attempts` smallint(5) UNSIGNED NOT NULL DEFAULT 0,
  `last_submission_attempt_at` datetime DEFAULT NULL,
  `last_sync_attempt_at` datetime DEFAULT NULL,
  `config` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`config`)),
  `remote_output_metadata` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`remote_output_metadata`)),
  `progress_percent` tinyint(3) UNSIGNED NOT NULL DEFAULT 0,
  `remote_progress` tinyint(3) UNSIGNED DEFAULT NULL,
  `started_at` datetime DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  `failed_at` datetime DEFAULT NULL,
  `failure_reason` text DEFAULT NULL,
  `created_by` bigint(20) UNSIGNED NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `analysis_jobs`
--

INSERT INTO `analysis_jobs` (`id`, `remote_job_id`, `correlation_id`, `exam_session_id`, `source_type`, `video_asset_id`, `camera_source_id`, `model_version_id`, `status`, `remote_status`, `submission_status`, `submission_attempts`, `last_submission_attempt_at`, `last_sync_attempt_at`, `config`, `remote_output_metadata`, `progress_percent`, `remote_progress`, `started_at`, `completed_at`, `failed_at`, `failure_reason`, `created_by`, `created_at`, `updated_at`, `deleted_at`) VALUES
(18, '34db0150-44fd-4576-bf53-0e4bfe568508', 'ccb2655e-5bcb-4867-bdfd-e8db977a07af', 1, 'recorded_video', 5, NULL, 1, 'completed', 'COMPLETED', NULL, 0, NULL, NULL, '{\"width\":640,\"height\":360,\"process_every_n_frames\":3,\"confidence\":0.25}', '{\"path\":\"outputs\\\\f3878eaf550f4470b75f7f4136899ece_annotated.mp4\",\"width\":640,\"height\":360,\"fps\":30,\"processed_frames\":231,\"checksum\":\"1843e969e7f4c9a12efc34c4c333b12659d0646adcc77300268e5e1a7fbca96d\",\"config_version\":\"v2.1-accuracy\",\"method_version\":\"geometric-v1\",\"behavior_config\":{\"window_size\":15,\"min_supporting\":8,\"max_missing\":4,\"min_duration_frames\":10,\"cooldown_frames\":45,\"leaving_absence_frames\":45,\"multiple_persons_threshold\":2,\"head_movement_switch_threshold\":4,\"head_movement_window\":15,\"tracking_lost_frames\":15,\"seat_region\":null,\"seat_occupancy_min_observations\":10,\"seat_departure_min_outside_observations\":1,\"b4_requires_seat_roi\":true,\"buffer_max_gap_frames\":120,\"multiple_persons_cooldown_frames\":90}}', 100, 100, '2026-12-09 08:00:16', '2026-12-09 08:00:21', NULL, NULL, 1, '2026-12-09 01:59:06', '2026-12-12 23:31:03', '2026-12-12 23:31:03'),
(19, 'b104a65e-8fcb-4093-9697-09a6233e9546', 'd821423f-7126-4981-8a13-93620ff04c90', 1, 'recorded_video', 6, NULL, 1, 'completed', 'COMPLETED', NULL, 0, NULL, NULL, '{\"width\":640,\"height\":360,\"process_every_n_frames\":3,\"confidence\":0.25}', '{\"path\":\"outputs\\\\8b3ef008110c49e09182c6ac8bda4a44_annotated.mp4\",\"width\":640,\"height\":360,\"fps\":30,\"processed_frames\":90,\"checksum\":\"052890d5669fdeb2857404b6c477ba7992c4483e191ef9dd780a7300e71086ea\",\"config_version\":\"v2.1-accuracy\",\"method_version\":\"hybrid-v1\",\"behavior_config\":{\"window_size\":15,\"min_supporting\":8,\"max_missing\":4,\"min_duration_frames\":10,\"cooldown_frames\":45,\"leaving_absence_frames\":45,\"multiple_persons_threshold\":2,\"head_movement_switch_threshold\":4,\"head_movement_window\":15,\"tracking_lost_frames\":15,\"seat_region\":null,\"seat_occupancy_min_observations\":10,\"seat_departure_min_outside_observations\":1,\"b4_requires_seat_roi\":true,\"buffer_max_gap_frames\":120,\"multiple_persons_cooldown_frames\":90,\"min_support_duration_seconds\":0.8}}', 100, 100, '2026-12-10 03:38:07', '2026-12-10 03:39:15', NULL, NULL, 1, '2026-12-09 21:38:06', '2026-12-12 23:31:05', '2026-12-12 23:31:05'),
(20, 'afd91c40-b17a-4a83-87de-f1b8ed1e1192', '2a7800c1-6fe6-499b-bf78-7004ed8908c0', 1, 'live_stream', NULL, 4, 1, 'cancelled', 'stopped', NULL, 0, NULL, NULL, '{\"source_type\":\"webcam\",\"identifier\":\"0\"}', NULL, 0, NULL, '2026-12-10 05:15:27', NULL, NULL, NULL, 1, '2026-12-09 23:15:27', '2026-12-09 23:46:31', '2026-12-09 23:46:31'),
(21, '2ec678a4-93d2-444e-a4ba-830c227bf98f', 'c66f97a0-1079-41dc-989c-e18ee6a68a1e', 1, 'live_stream', NULL, 4, 1, 'processing', 'monitoring', NULL, 0, NULL, NULL, '{\"source_type\":\"webcam\",\"identifier\":\"0\"}', NULL, 0, NULL, '2026-12-10 05:24:42', NULL, NULL, NULL, 1, '2026-12-09 23:24:42', '2026-12-09 23:53:32', '2026-12-09 23:53:32'),
(22, '9ac762b6-8531-45cd-9184-42d8d29a426b', '4fa93ecc-29d2-4037-80a9-1000b375008b', 1, 'recorded_video', 7, NULL, 1, 'completed', 'completed', NULL, 0, NULL, NULL, '{\"width\":640,\"height\":360,\"process_every_n_frames\":3,\"confidence\":0.25}', '{\"path\":\"outputs\\\\a997b836d9ad46f2b99f208701d28b38_annotated.mp4\",\"width\":640,\"height\":360,\"fps\":30,\"processed_frames\":231,\"checksum\":\"d5ae3ad8f43b5697e1ef7b2349ca6f892ade008f8abee94357eab8ec61920402\",\"config_version\":\"v2.1-accuracy\",\"method_version\":\"hybrid-v1\",\"behavior_config\":{\"window_size\":15,\"min_supporting\":8,\"max_missing\":4,\"min_duration_frames\":10,\"cooldown_frames\":45,\"leaving_absence_frames\":45,\"multiple_persons_threshold\":2,\"head_movement_switch_threshold\":4,\"head_movement_window\":15,\"tracking_lost_frames\":15,\"seat_region\":null,\"seat_occupancy_min_observations\":10,\"seat_departure_min_outside_observations\":1,\"b4_requires_seat_roi\":true,\"buffer_max_gap_frames\":120,\"multiple_persons_cooldown_frames\":90,\"min_support_duration_seconds\":0.8}}', 100, 100, '2026-12-13 03:36:06', '2026-12-13 03:36:32', NULL, NULL, 1, '2026-12-12 21:36:04', '2026-12-12 23:31:07', '2026-12-12 23:31:07'),
(23, '01872a1c-5dcb-4ff5-a53a-cc7c147d4490', 'e6a480e4-cf72-45bf-96d6-979323b79eae', 1, 'live_stream', NULL, NULL, 1, 'cancelled', 'stopped', NULL, 0, NULL, '2026-12-13 05:26:32', '{\"source_type\":\"webcam\",\"identifier\":\"0\"}', '{\"source\":\"live_stream\",\"live_session_id\":\"01872a1c-5dcb-4ff5-a53a-cc7c147d4490\",\"state\":\"stopped\",\"health\":\"unknown\",\"display_status\":\"monitoring_stopped\",\"camera_opened\":false,\"capture_running\":false,\"camera_backend\":\"DSHOW\",\"camera_index\":0,\"frames_captured\":1805,\"frames_processed\":1805,\"processing_fps\":10.862058680192503,\"preview_fps\":30.68456591875105,\"preview_frames_emitted\":3,\"latency_ms\":1620.7523345947266,\"alert_latency_ms\":null,\"dropped_frames\":1800,\"reconnect_count\":0,\"last_frame_timestamp\":1797139668.9705553,\"last_frame_age_seconds\":2.07334303855896,\"inference_status\":\"stopped\",\"safe_error_code\":null,\"started_at\":\"2026-12-13T05:25:05+00:00\",\"stopped_at\":\"2026-12-13T05:27:51+00:00\",\"duration_seconds\":166.034,\"events_total_remote\":0,\"events_imported\":0,\"synced_at\":\"2026-12-13T05:27:51+00:00\"}', 0, NULL, '2026-12-13 05:25:05', '2026-12-13 05:27:51', NULL, NULL, 1, '2026-12-12 23:25:05', '2026-12-12 23:31:00', '2026-12-12 23:31:00'),
(24, 'f4ea3801-c802-43b9-9ee4-b8a4b0423f2f', '9c705435-ea2f-44b7-8a6a-86c950977d74', 1, 'live_stream', NULL, 4, 1, 'cancelled', 'stopped', NULL, 0, NULL, NULL, '{\"source_type\":\"webcam\",\"identifier\":\"0\"}', '{\"source\":\"live_stream\",\"live_session_id\":\"f4ea3801-c802-43b9-9ee4-b8a4b0423f2f\",\"state\":\"stopped\",\"health\":\"unknown\",\"display_status\":\"monitoring_stopped\",\"camera_opened\":false,\"capture_running\":false,\"camera_backend\":\"DSHOW\",\"camera_index\":0,\"frames_captured\":1515,\"frames_processed\":1515,\"processing_fps\":8.428302756243257,\"preview_fps\":2.179793795573652,\"preview_frames_emitted\":4,\"latency_ms\":74.03397560119629,\"alert_latency_ms\":null,\"dropped_frames\":1509,\"reconnect_count\":0,\"last_frame_timestamp\":1797139824.75976,\"last_frame_age_seconds\":0.6939868927001953,\"inference_status\":\"stopped\",\"safe_error_code\":null,\"started_at\":\"2026-12-13T05:28:04+00:00\",\"stopped_at\":\"2026-12-13T05:30:25+00:00\",\"duration_seconds\":141.43,\"events_total_remote\":0,\"events_imported\":0,\"synced_at\":\"2026-12-13T05:30:25+00:00\"}', 0, NULL, '2026-12-13 05:28:04', '2026-12-13 05:30:25', NULL, NULL, 1, '2026-12-12 23:28:04', '2026-12-12 23:30:57', '2026-12-12 23:30:57'),
(25, 'faecbbed-ddc4-40c2-84c0-d2c31ba12291', '917cdb19-1912-4e69-a071-8882783fbb33', 1, 'live_stream', NULL, NULL, 1, 'cancelled', 'stopped', NULL, 0, NULL, NULL, '{\"source_type\":\"webcam\",\"identifier\":\"0\"}', '{\"source\":\"live_stream\",\"live_session_id\":\"faecbbed-ddc4-40c2-84c0-d2c31ba12291\",\"state\":\"stopped\",\"health\":\"unknown\",\"display_status\":\"monitoring_stopped\",\"camera_opened\":false,\"capture_running\":false,\"camera_backend\":\"DSHOW\",\"camera_index\":0,\"frames_captured\":94,\"frames_processed\":94,\"processing_fps\":14.406890837638217,\"preview_fps\":39.34545318099097,\"preview_frames_emitted\":3,\"latency_ms\":30.570268630981445,\"alert_latency_ms\":null,\"dropped_frames\":89,\"reconnect_count\":0,\"last_frame_timestamp\":1797140627.5596342,\"last_frame_age_seconds\":0.49805736541748047,\"inference_status\":\"stopped\",\"safe_error_code\":null,\"started_at\":\"2026-12-13T05:43:40+00:00\",\"stopped_at\":\"2026-12-13T05:43:48+00:00\",\"duration_seconds\":8.046,\"events_total_remote\":0,\"events_imported\":0,\"synced_at\":\"2026-12-13T05:43:48+00:00\"}', 0, NULL, '2026-12-13 05:43:40', '2026-12-13 05:43:48', NULL, NULL, 1, '2026-12-12 23:43:40', '2026-12-12 23:48:17', '2026-12-12 23:48:17'),
(26, 'dd5aae19-b1f8-49ce-a8f2-6ca3b6f8a279', '70905e8f-a978-4d36-b619-19cb5e00a9b6', 1, 'live_stream', NULL, NULL, 1, 'cancelled', 'stopped', NULL, 0, NULL, NULL, '{\"source_type\":\"webcam\",\"identifier\":\"0\"}', '{\"source\":\"live_stream\",\"live_session_id\":\"dd5aae19-b1f8-49ce-a8f2-6ca3b6f8a279\",\"state\":\"stopped\",\"health\":\"unknown\",\"display_status\":\"monitoring_stopped\",\"camera_opened\":false,\"capture_running\":false,\"camera_backend\":\"DSHOW\",\"camera_index\":0,\"frames_captured\":54,\"frames_processed\":54,\"processing_fps\":13.919719293921721,\"preview_fps\":42.29344116001069,\"preview_frames_emitted\":3,\"latency_ms\":28.89251708984375,\"alert_latency_ms\":null,\"dropped_frames\":49,\"reconnect_count\":0,\"last_frame_timestamp\":1797140633.817426,\"last_frame_age_seconds\":0.4493546485900879,\"inference_status\":\"stopped\",\"safe_error_code\":null,\"started_at\":\"2026-12-13T05:43:49+00:00\",\"stopped_at\":\"2026-12-13T05:43:54+00:00\",\"duration_seconds\":5.259,\"events_total_remote\":0,\"events_imported\":0,\"synced_at\":\"2026-12-13T05:43:54+00:00\"}', 0, NULL, '2026-12-13 05:43:49', '2026-12-13 05:43:54', NULL, NULL, 1, '2026-12-12 23:43:49', '2026-12-12 23:48:19', '2026-12-12 23:48:19'),
(27, 'f1e67cd5-3c55-4570-b931-1b6ad0924d62', 'e5107685-dfa2-41c9-971b-19e13c9e4509', 1, 'live_stream', NULL, 4, 1, 'cancelled', 'stopped', NULL, 0, NULL, NULL, '{\"source_type\":\"webcam\",\"identifier\":\"0\"}', '{\"source\":\"live_stream\",\"live_session_id\":\"f1e67cd5-3c55-4570-b931-1b6ad0924d62\",\"state\":\"stopped\",\"health\":\"unknown\",\"display_status\":\"monitoring_stopped\",\"camera_opened\":false,\"capture_running\":false,\"camera_backend\":\"DSHOW\",\"camera_index\":0,\"frames_captured\":137,\"frames_processed\":137,\"processing_fps\":9.909984094695767,\"preview_fps\":0.4594181227787911,\"preview_frames_emitted\":4,\"latency_ms\":67.23213195800781,\"alert_latency_ms\":null,\"dropped_frames\":131,\"reconnect_count\":0,\"last_frame_timestamp\":1797142271.02241,\"last_frame_age_seconds\":0.7077608108520508,\"inference_status\":\"stopped\",\"safe_error_code\":null,\"started_at\":\"2026-12-13T06:10:48+00:00\",\"stopped_at\":\"2026-12-13T06:11:11+00:00\",\"duration_seconds\":23.696,\"events_total_remote\":0,\"events_imported\":0,\"synced_at\":\"2026-12-13T06:11:11+00:00\"}', 0, NULL, '2026-12-13 06:10:48', '2026-12-13 06:11:11', NULL, NULL, 1, '2026-12-13 00:10:48', '2026-12-13 00:11:11', NULL),
(28, 'bd63715f-fa64-426d-a195-8046bb61442c', '99c1609b-b1a9-49f0-bbfb-07e0745cdf14', 1, 'live_stream', NULL, 4, 1, 'cancelled', 'stopped', NULL, 0, NULL, NULL, '{\"source_type\":\"webcam\",\"identifier\":\"0\"}', '{\"source\":\"live_stream\",\"live_session_id\":\"bd63715f-fa64-426d-a195-8046bb61442c\",\"state\":\"stopped\",\"health\":\"unknown\",\"display_status\":\"monitoring_stopped\",\"camera_opened\":false,\"capture_running\":false,\"camera_backend\":\"DSHOW\",\"camera_index\":0,\"frames_captured\":122,\"frames_processed\":122,\"processing_fps\":9.311331881792716,\"preview_fps\":2.436485379630042,\"preview_frames_emitted\":4,\"latency_ms\":164.40963745117188,\"alert_latency_ms\":null,\"dropped_frames\":116,\"reconnect_count\":0,\"last_frame_timestamp\":1797142303.8598459,\"last_frame_age_seconds\":0.5962538719177246,\"inference_status\":\"stopped\",\"safe_error_code\":null,\"started_at\":\"2026-12-13T06:11:29+00:00\",\"stopped_at\":\"2026-12-13T06:11:44+00:00\",\"duration_seconds\":15.433,\"events_total_remote\":0,\"events_imported\":0,\"synced_at\":\"2026-12-13T06:11:44+00:00\"}', 0, NULL, '2026-12-13 06:11:29', '2026-12-13 06:11:44', NULL, NULL, 1, '2026-12-13 00:11:29', '2026-12-13 00:11:44', NULL),
(29, '8fb22966-c794-4dc6-94f6-d44a0931e507', '468baff0-c47c-481d-a9f4-432a36ac7764', 1, 'live_stream', NULL, 4, 1, 'cancelled', 'stopped', NULL, 0, NULL, NULL, '{\"source_type\":\"webcam\",\"identifier\":\"0\"}', '{\"source\":\"live_stream\",\"live_session_id\":\"8fb22966-c794-4dc6-94f6-d44a0931e507\",\"state\":\"stopped\",\"health\":\"unknown\",\"display_status\":\"monitoring_stopped\",\"camera_opened\":false,\"capture_running\":false,\"camera_backend\":\"DSHOW\",\"camera_index\":0,\"frames_captured\":389,\"frames_processed\":389,\"processing_fps\":12.453582177003526,\"preview_fps\":2.5325460507764643,\"preview_frames_emitted\":4,\"latency_ms\":64.80979919433594,\"alert_latency_ms\":null,\"dropped_frames\":383,\"reconnect_count\":0,\"last_frame_timestamp\":1797142405.7364302,\"last_frame_age_seconds\":0.9459898471832275,\"inference_status\":\"stopped\",\"safe_error_code\":null,\"started_at\":\"2026-12-13T06:12:54+00:00\",\"stopped_at\":\"2026-12-13T06:13:26+00:00\",\"duration_seconds\":32.661,\"events_total_remote\":0,\"events_imported\":0,\"synced_at\":\"2026-12-13T06:13:26+00:00\"}', 0, NULL, '2026-12-13 06:12:54', '2026-12-13 06:13:26', NULL, NULL, 1, '2026-12-13 00:12:54', '2026-12-13 00:13:26', NULL),
(30, '24be1f9f-024c-4512-87e8-b46c8a5ca708', '7cabac86-f08a-4108-940b-088c40214f6f', 1, 'live_stream', NULL, NULL, 1, 'cancelled', 'stopped', NULL, 0, NULL, NULL, '{\"source_type\":\"webcam\",\"identifier\":\"0\"}', '{\"source\":\"live_stream\",\"live_session_id\":\"24be1f9f-024c-4512-87e8-b46c8a5ca708\",\"state\":\"stopped\",\"health\":\"unknown\",\"display_status\":\"monitoring_stopped\",\"camera_opened\":false,\"capture_running\":false,\"camera_backend\":\"DSHOW\",\"camera_index\":0,\"frames_captured\":4723,\"frames_processed\":4723,\"processing_fps\":13.702239918827924,\"preview_fps\":13.707493922805,\"preview_frames_emitted\":4728,\"preview_frames_generated\":4723,\"preview_frame_sequence\":4723,\"preview_delivery_status\":\"ended\",\"last_preview_emit_age_seconds\":0.7450954914093018,\"last_preview_frame_timestamp\":1797149637.1541135,\"preview_frame_age_seconds\":0.5818817615509033,\"active_preview_clients\":2,\"preview_disconnect_count\":8,\"person_detections\":0,\"phone_detections\":0,\"frames_with_person\":0,\"frames_with_phone\":0,\"last_detection_at\":null,\"tracks_seen\":0,\"orientation_method\":\"hybrid-v1\",\"latency_ms\":79.37169075012207,\"alert_latency_ms\":null,\"dropped_frames\":0,\"reconnect_count\":0,\"last_frame_timestamp\":1797149637.0706124,\"last_frame_age_seconds\":0.6653828620910645,\"inference_status\":\"stopped\",\"safe_error_code\":null,\"started_at\":\"2026-12-13T08:08:03+00:00\",\"stopped_at\":\"2026-12-13T08:13:57+00:00\",\"duration_seconds\":354.705,\"events_total_remote\":0,\"events_imported\":0,\"synced_at\":\"2026-12-13T08:13:57+00:00\"}', 0, NULL, '2026-12-13 08:08:03', '2026-12-13 08:13:57', NULL, NULL, 1, '2026-12-13 02:08:03', '2026-12-13 02:13:57', NULL),
(31, '93bad968-1e21-4cba-85ac-021b56edfc33', 'd896fe33-f594-426e-9673-52aa54b9f60a', 1, 'live_stream', NULL, 4, 1, 'cancelled', 'stopped', NULL, 0, NULL, NULL, '{\"source_type\":\"webcam\",\"identifier\":\"0\"}', '{\"source\":\"live_stream\",\"live_session_id\":\"93bad968-1e21-4cba-85ac-021b56edfc33\",\"state\":\"stopped\",\"health\":\"unknown\",\"display_status\":\"monitoring_stopped\",\"camera_opened\":false,\"capture_running\":false,\"camera_backend\":\"DSHOW\",\"camera_index\":0,\"frames_captured\":140,\"frames_processed\":140,\"processing_fps\":14.599968572411749,\"preview_fps\":14.600180828266472,\"preview_frames_emitted\":125,\"preview_frames_generated\":140,\"preview_frame_sequence\":140,\"preview_delivery_status\":\"ended\",\"last_preview_emit_age_seconds\":0.9079155921936035,\"last_preview_frame_timestamp\":1797152415.346774,\"preview_frame_age_seconds\":0.6515552997589111,\"active_preview_clients\":0,\"preview_disconnect_count\":1,\"person_detections\":0,\"phone_detections\":0,\"frames_with_person\":0,\"frames_with_phone\":0,\"last_detection_at\":null,\"tracks_seen\":0,\"orientation_method\":\"hybrid-v1\",\"latency_ms\":87.58902549743652,\"alert_latency_ms\":null,\"dropped_frames\":0,\"reconnect_count\":0,\"last_frame_timestamp\":1797152415.2545435,\"last_frame_age_seconds\":0.7437858581542969,\"inference_status\":\"stopped\",\"safe_error_code\":null,\"started_at\":\"2026-12-13T09:00:03+00:00\",\"stopped_at\":\"2026-12-13T09:00:15+00:00\",\"duration_seconds\":12.988,\"events_total_remote\":0,\"events_imported\":0,\"synced_at\":\"2026-12-13T09:00:16+00:00\"}', 0, NULL, '2026-12-13 09:00:03', '2026-12-13 09:00:15', NULL, NULL, 1, '2026-12-13 03:00:03', '2026-12-13 03:00:16', NULL),
(32, '8f35cbc7-016d-4420-91c0-3341ae27a516', 'a23148e2-8343-474b-8078-0b9f3657ef9f', 1, 'live_stream', NULL, 4, 1, 'cancelled', 'stopped', NULL, 0, NULL, NULL, '{\"source_type\":\"webcam\",\"identifier\":\"0\"}', '{\"source\":\"live_stream\",\"live_session_id\":\"8f35cbc7-016d-4420-91c0-3341ae27a516\",\"state\":\"stopped\",\"health\":\"unknown\",\"display_status\":\"monitoring_stopped\",\"camera_opened\":false,\"capture_running\":false,\"camera_backend\":\"DSHOW\",\"camera_index\":0,\"frames_captured\":34,\"frames_processed\":34,\"processing_fps\":12.887419461794032,\"preview_fps\":null,\"preview_frames_emitted\":0,\"preview_frames_generated\":34,\"preview_frame_sequence\":34,\"preview_delivery_status\":\"ended\",\"last_preview_emit_age_seconds\":null,\"last_preview_frame_timestamp\":1797152419.6484225,\"preview_frame_age_seconds\":0.6508991718292236,\"active_preview_clients\":0,\"preview_disconnect_count\":0,\"person_detections\":0,\"phone_detections\":0,\"frames_with_person\":0,\"frames_with_phone\":0,\"last_detection_at\":null,\"tracks_seen\":0,\"orientation_method\":\"hybrid-v1\",\"latency_ms\":65.7966136932373,\"alert_latency_ms\":null,\"dropped_frames\":0,\"reconnect_count\":0,\"last_frame_timestamp\":1797152419.578832,\"last_frame_age_seconds\":0.7204897403717041,\"inference_status\":\"stopped\",\"safe_error_code\":null,\"started_at\":\"2026-12-13T09:00:16+00:00\",\"stopped_at\":\"2026-12-13T09:00:20+00:00\",\"duration_seconds\":4.284,\"events_total_remote\":0,\"events_imported\":0,\"synced_at\":\"2026-12-13T09:00:20+00:00\"}', 0, NULL, '2026-12-13 09:00:16', '2026-12-13 09:00:20', NULL, NULL, 1, '2026-12-13 03:00:16', '2026-12-13 03:00:20', NULL),
(33, '854026f6-3cb3-4e3b-8324-c6756908698f', '8c07079d-09bf-4a23-b83b-5eac3c428d6d', 1, 'live_stream', NULL, NULL, 1, 'cancelled', 'stopped', NULL, 0, NULL, NULL, '{\"source_type\":\"webcam\",\"identifier\":\"0\"}', '{\"source\":\"live_stream\",\"live_session_id\":\"854026f6-3cb3-4e3b-8324-c6756908698f\",\"state\":\"stopped\",\"health\":\"unknown\",\"display_status\":\"monitoring_stopped\",\"camera_opened\":false,\"capture_running\":false,\"camera_backend\":\"DSHOW\",\"camera_index\":0,\"frames_captured\":7,\"frames_processed\":7,\"processing_fps\":7.706514662568909,\"preview_fps\":null,\"preview_frames_emitted\":0,\"preview_frames_generated\":7,\"preview_frame_sequence\":7,\"preview_delivery_status\":\"ended\",\"last_preview_emit_age_seconds\":null,\"last_preview_frame_timestamp\":1797154515.985873,\"preview_frame_age_seconds\":1.1557021141052246,\"active_preview_clients\":0,\"preview_disconnect_count\":0,\"person_detections\":0,\"phone_detections\":0,\"frames_with_person\":0,\"frames_with_phone\":0,\"last_detection_at\":null,\"tracks_seen\":0,\"orientation_method\":\"hybrid-v1\",\"latency_ms\":30.35736083984375,\"alert_latency_ms\":null,\"dropped_frames\":0,\"reconnect_count\":0,\"last_frame_timestamp\":1797154515.9523656,\"last_frame_age_seconds\":1.1892094612121582,\"inference_status\":\"stopped\",\"safe_error_code\":null,\"started_at\":\"2026-12-13T09:35:13+00:00\",\"stopped_at\":\"2026-12-13T09:35:17+00:00\",\"duration_seconds\":4.132,\"events_total_remote\":0,\"events_imported\":0,\"synced_at\":\"2026-12-13T09:35:17+00:00\"}', 0, NULL, '2026-12-13 09:35:13', '2026-12-13 09:35:17', NULL, NULL, 1, '2026-12-13 03:35:14', '2026-12-13 03:35:17', NULL),
(34, '1a4a9f72-84c8-49fa-887e-fc3f9856e3ab', 'b7564a3f-e50c-47ce-bdb2-571dc1497b0d', 1, 'recorded_video', 6, NULL, 1, 'completed', 'COMPLETED', 'SUBMITTED', 1, '2026-12-13 09:35:49', NULL, '{\"width\":640,\"height\":360,\"process_every_n_frames\":3,\"confidence\":0.25}', '{\"path\":\"outputs\\\\f8993f0424d242f99b5290c0d0fe585b_annotated.mp4\",\"width\":640,\"height\":360,\"fps\":30,\"processed_frames\":90,\"checksum\":\"e961aa1a2b28070795d6e76d5dbcaae7d3828bf5e7764a3c06df1b8555af0369\",\"config_version\":\"v2.1-accuracy\",\"method_version\":\"hybrid-v1\",\"behavior_config\":{\"window_size\":15,\"min_supporting\":8,\"max_missing\":4,\"min_duration_frames\":10,\"cooldown_frames\":45,\"leaving_absence_frames\":45,\"multiple_persons_threshold\":2,\"head_movement_switch_threshold\":4,\"head_movement_window\":15,\"tracking_lost_frames\":15,\"seat_region\":null,\"seat_occupancy_min_observations\":10,\"seat_departure_min_outside_observations\":1,\"b4_requires_seat_roi\":true,\"buffer_max_gap_frames\":120,\"multiple_persons_cooldown_frames\":90,\"min_support_duration_seconds\":0.8}}', 100, 100, '2026-12-13 09:35:49', '2026-12-13 09:36:10', NULL, NULL, 1, '2026-12-13 03:35:48', '2026-12-13 03:36:10', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `audit_logs`
--

CREATE TABLE `audit_logs` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `actor_id` bigint(20) UNSIGNED DEFAULT NULL,
  `action` varchar(100) NOT NULL,
  `target_type` varchar(100) DEFAULT NULL,
  `target_id` varchar(100) DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `correlation_id` varchar(36) DEFAULT NULL,
  `metadata` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`metadata`)),
  `result` enum('success','failure') NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `audit_logs`
--

INSERT INTO `audit_logs` (`id`, `actor_id`, `action`, `target_type`, `target_id`, `ip_address`, `user_agent`, `correlation_id`, `metadata`, `result`, `created_at`) VALUES
(2071, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-09 09:00:39'),
(2072, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-09 09:03:07'),
(2073, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-09 09:21:43'),
(2074, 1, 'report_viewed', 'analysis_job', '18', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-09 09:21:47'),
(2075, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-09 09:21:52'),
(2076, 1, 'report_downloaded', 'analysis_job', '18', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-09 09:21:53'),
(2077, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-09 09:24:21'),
(2078, 6, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-10 03:25:46'),
(2079, 6, 'report_viewed', 'analysis_job', '18', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-10 03:25:50'),
(2080, 6, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-10 03:26:02'),
(2081, 6, 'report_viewed', 'analysis_job', '18', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-10 03:26:07'),
(2082, 6, 'report_downloaded', 'analysis_job', '18', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-10 03:26:09'),
(2083, 6, 'report_downloaded', 'analysis_job', '18', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-10 03:26:12'),
(2084, NULL, 'job_processing', 'analysis_job', '19', '127.0.0.1', 'Symfony', NULL, '{\"file_size\":1249873,\"correlation_id\":\"d821423f-7126-4981-8a13-93620ff04c90\"}', 'success', '2026-12-10 03:38:07'),
(2085, NULL, 'job_submitted', 'analysis_job', '19', '127.0.0.1', 'Symfony', NULL, '{\"correlation_id\":\"d821423f-7126-4981-8a13-93620ff04c90\",\"file_size\":1249873}', 'success', '2026-12-10 03:38:07'),
(2086, NULL, 'job_remote_created', 'analysis_job', '19', '127.0.0.1', 'Symfony', NULL, '{\"remote_job_id\":\"b104a65e-8fcb-4093-9697-09a6233e9546\",\"remote_status\":\"completed\",\"correlation_id\":\"d821423f-7126-4981-8a13-93620ff04c90\"}', 'success', '2026-12-10 03:38:20'),
(2087, NULL, 'job_completed', 'analysis_job', '19', '127.0.0.1', 'Symfony', NULL, '{\"remote_job_id\":\"b104a65e-8fcb-4093-9697-09a6233e9546\",\"events_imported\":2,\"events_received\":2,\"evidence_imported\":4,\"evidence_received\":4,\"metrics_imported\":1}', 'success', '2026-12-10 03:38:23'),
(2088, NULL, 'job_recovery_resumed', 'analysis_job', '19', '127.0.0.1', 'Symfony', NULL, '{\"remote_job_id\":\"b104a65e-8fcb-4093-9697-09a6233e9546\",\"previous_status\":\"processing\",\"correlation_id\":\"d821423f-7126-4981-8a13-93620ff04c90\"}', 'success', '2026-12-10 03:39:14'),
(2089, NULL, 'job_completed', 'analysis_job', '19', '127.0.0.1', 'Symfony', NULL, '{\"remote_job_id\":\"b104a65e-8fcb-4093-9697-09a6233e9546\",\"events_imported\":0,\"events_received\":2,\"evidence_imported\":4,\"evidence_received\":4,\"metrics_imported\":1}', 'success', '2026-12-10 03:39:15'),
(2090, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-10 03:49:38'),
(2091, 1, 'event_viewed', 'detection_event', '912', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-10 03:50:47'),
(2092, 1, 'evidence_accessed', 'event_evidence', '925', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-10 03:50:48'),
(2093, 1, 'evidence_accessed', 'event_evidence', '926', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-10 03:50:48'),
(2094, 1, 'evidence_accessed', 'event_evidence', '925', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-10 03:52:04'),
(2095, 1, 'evidence_accessed', 'event_evidence', '927', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-10 03:52:09'),
(2096, 1, 'event_reviewed', 'detection_event', '912', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"decision\":\"needs_further_review\"}', 'success', '2026-12-10 03:52:31'),
(2097, 1, 'event_viewed', 'detection_event', '912', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-10 03:52:31'),
(2098, 1, 'evidence_accessed', 'event_evidence', '925', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-10 03:52:31'),
(2099, 1, 'evidence_accessed', 'event_evidence', '926', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-10 03:52:31'),
(2100, 1, 'event_viewed', 'detection_event', '913', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-10 03:52:40'),
(2101, 1, 'evidence_accessed', 'event_evidence', '928', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-10 03:52:40'),
(2102, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-10 03:54:06'),
(2103, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-10 03:54:07'),
(2104, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-10 03:54:08'),
(2105, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-10 03:54:08'),
(2106, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-10 03:54:09'),
(2107, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-10 03:54:10'),
(2108, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-10 03:54:10'),
(2109, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-10 03:54:11'),
(2110, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-10 03:54:12'),
(2111, 1, 'evidence_accessed', 'event_evidence', '925', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', NULL, NULL, 'success', '2026-12-10 03:54:39'),
(2112, 1, 'evidence_accessed', 'event_evidence', '926', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', NULL, NULL, 'success', '2026-12-10 03:54:39'),
(2113, 1, 'evidence_accessed', 'event_evidence', '927', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', NULL, NULL, 'success', '2026-12-10 03:54:39'),
(2114, 1, 'evidence_accessed', 'event_evidence', '928', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', NULL, NULL, 'success', '2026-12-10 03:54:39'),
(2115, 1, 'evidence_accessed', 'event_evidence', '925', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-10 03:57:32'),
(2116, 1, 'evidence_accessed', 'event_evidence', '927', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-10 03:57:32'),
(2117, 1, 'evidence_accessed', 'event_evidence', '928', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-10 03:57:32'),
(2118, 1, 'evidence_accessed', 'event_evidence', '926', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-10 03:57:32'),
(2119, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-10 04:03:02'),
(2120, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-10 04:07:16'),
(2121, 1, 'evidence_accessed', 'event_evidence', '925', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', NULL, NULL, 'success', '2026-12-10 04:07:24'),
(2122, 1, 'evidence_accessed', 'event_evidence', '926', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', NULL, NULL, 'success', '2026-12-10 04:07:25'),
(2123, 1, 'evidence_accessed', 'event_evidence', '927', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', NULL, NULL, 'success', '2026-12-10 04:07:26'),
(2124, 1, 'evidence_accessed', 'event_evidence', '928', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', NULL, NULL, 'success', '2026-12-10 04:07:26'),
(2125, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-10 04:08:27'),
(2126, 1, 'evidence_accessed', 'event_evidence', '925', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', NULL, NULL, 'success', '2026-12-10 04:08:30'),
(2127, 1, 'evidence_accessed', 'event_evidence', '926', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', NULL, NULL, 'success', '2026-12-10 04:08:30'),
(2128, 1, 'evidence_accessed', 'event_evidence', '927', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', NULL, NULL, 'success', '2026-12-10 04:08:30'),
(2129, 1, 'evidence_accessed', 'event_evidence', '928', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', NULL, NULL, 'success', '2026-12-10 04:08:30'),
(2130, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-10 04:09:30'),
(2131, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-10 04:09:31'),
(2132, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-10 04:09:32'),
(2133, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-10 04:09:32'),
(2134, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-10 04:09:33'),
(2135, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-10 04:09:34'),
(2136, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-10 04:09:35'),
(2137, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-10 04:09:36'),
(2138, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-10 04:09:37'),
(2139, 1, 'evidence_accessed', 'event_evidence', '925', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', NULL, NULL, 'success', '2026-12-10 04:10:01'),
(2140, 1, 'evidence_accessed', 'event_evidence', '926', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', NULL, NULL, 'success', '2026-12-10 04:10:02'),
(2141, 1, 'evidence_accessed', 'event_evidence', '927', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', NULL, NULL, 'success', '2026-12-10 04:10:02'),
(2142, 1, 'evidence_accessed', 'event_evidence', '928', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', NULL, NULL, 'success', '2026-12-10 04:10:02'),
(2143, 1, 'evidence_accessed', 'event_evidence', '925', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-10 04:21:56'),
(2144, 1, 'evidence_accessed', 'event_evidence', '926', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-10 04:21:56'),
(2145, 1, 'evidence_accessed', 'event_evidence', '927', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-10 04:21:56'),
(2146, 1, 'evidence_accessed', 'event_evidence', '928', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-10 04:21:56'),
(2147, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-10 04:21:57'),
(2148, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-10 04:22:05'),
(2149, 1, 'evidence_accessed', 'event_evidence', '925', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-10 05:04:14'),
(2150, 1, 'evidence_accessed', 'event_evidence', '926', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-10 05:04:14'),
(2151, 1, 'evidence_accessed', 'event_evidence', '927', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-10 05:04:14'),
(2152, 1, 'evidence_accessed', 'event_evidence', '928', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-10 05:04:14'),
(2153, 1, 'videoasset.force_delete', 'videoasset', '4', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"reason\":\"video assets with analysis history are retained; permanent deletion is restricted\",\"permanent\":false,\"bulk\":true}', 'failure', '2026-12-10 05:04:49'),
(2154, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-10 05:04:55'),
(2155, 1, 'camera_created', 'camera_source', '4', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-10 05:09:31'),
(2156, 1, 'camera_updated', 'camera_source', '2', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-10 05:09:36'),
(2157, 1, 'live_start', 'exam_session', '1', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"session_id\":\"afd91c40-b17a-4a83-87de-f1b8ed1e1192\",\"correlation_id\":\"2a7800c1-6fe6-499b-bf78-7004ed8908c0\"}', 'success', '2026-12-10 05:15:27'),
(2158, 1, 'live_stop', 'exam_session', 'afd91c40-b17a-4a83-87de-f1b8ed1e1192', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"correlation_id\":\"c9459d72-022f-422d-9a8a-3d7b35174408\"}', 'success', '2026-12-10 05:20:12'),
(2159, 1, 'live_start', 'exam_session', '1', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"session_id\":\"2ec678a4-93d2-444e-a4ba-830c227bf98f\",\"correlation_id\":\"c66f97a0-1079-41dc-989c-e18ee6a68a1e\"}', 'success', '2026-12-10 05:24:42'),
(2160, 1, 'report_viewed', 'analysis_job', '21', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-10 05:29:02'),
(2161, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-10 05:37:00'),
(2162, 1, 'report_downloaded', 'analysis_job', '19', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-10 05:37:07'),
(2163, 1, 'report_downloaded', 'analysis_job', '19', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-10 05:37:11'),
(2164, 1, 'report_viewed', 'analysis_job', '19', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-10 05:37:18'),
(2165, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-10 05:37:26'),
(2166, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-10 05:37:35'),
(2167, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-10 05:38:02'),
(2168, 1, 'camera_deleted', 'camera_source', '2', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-10 05:40:05'),
(2169, 1, 'evidence_accessed', 'event_evidence', '925', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-10 05:40:39'),
(2170, 1, 'evidence_accessed', 'event_evidence', '926', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-10 05:40:39'),
(2171, 1, 'evidence_accessed', 'event_evidence', '927', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-10 05:40:39'),
(2172, 1, 'evidence_accessed', 'event_evidence', '928', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-10 05:40:39'),
(2173, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-10 05:40:47'),
(2174, 1, 'job_deleted', 'analysis_job', '20', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"soft_deleted\":true}', 'success', '2026-12-10 05:46:31'),
(2175, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-10 05:48:56'),
(2176, 1, 'event_viewed', 'detection_event', '912', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-10 05:49:22'),
(2177, 1, 'report_viewed', 'analysis_job', '21', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-10 05:52:46'),
(2178, 1, 'report_downloaded', 'analysis_job', '21', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-10 05:52:57'),
(2179, 1, 'report_downloaded', 'analysis_job', '21', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-10 05:52:58'),
(2180, 1, 'job_deleted', 'analysis_job', '21', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"soft_deleted\":true}', 'success', '2026-12-10 05:53:32'),
(2181, 1, 'camerasource.force_delete', 'camerasource', '2', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"permanent\":true}', 'success', '2026-12-10 05:53:42'),
(2182, 1, 'security_unblock_pair', 'login_security_event', '', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"email\":\"admin@example.com\",\"ip\":\"127.0.0.1\"}', 'success', '2026-12-10 05:54:04'),
(2183, 1, 'security_unblock_pair', 'login_security_event', '', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"email\":\"admin@example.com\",\"ip\":\"127.0.0.1\"}', 'success', '2026-12-10 05:54:11'),
(2184, 1, 'security_unblock_pair', 'login_security_event', '', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"email\":\"admin@example.com\",\"ip\":\"127.0.0.1\"}', 'success', '2026-12-10 05:54:14'),
(2185, 1, 'security_unblock_pair', 'login_security_event', '', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"email\":\"admin@example.com\",\"ip\":\"127.0.0.1\"}', 'success', '2026-12-10 05:54:23'),
(2186, 1, 'security_unblock_pair', 'login_security_event', '', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"email\":\"admin@example.com\",\"ip\":\"127.0.0.1\"}', 'success', '2026-12-10 05:54:29'),
(2187, 1, 'video_delete_blocked', 'video_asset', '5', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, '{\"reason\":\"linked_jobs_exist\",\"linked_count\":1}', 'failure', '2026-12-13 03:30:37'),
(2188, 1, 'video_uploaded', 'video_asset', '7', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, '{\"original\":\"student-exam.mp4\",\"size\":7513736}', 'success', '2026-12-13 03:30:55'),
(2189, 1, 'video_delete_blocked', 'video_asset', '5', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, '{\"reason\":\"linked_jobs_exist\",\"linked_count\":1}', 'failure', '2026-12-13 03:31:01'),
(2190, 1, 'evidence_accessed', 'event_evidence', '925', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, NULL, 'success', '2026-12-13 03:35:46'),
(2191, 1, 'evidence_accessed', 'event_evidence', '926', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, NULL, 'success', '2026-12-13 03:35:46'),
(2192, 1, 'evidence_accessed', 'event_evidence', '927', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, NULL, 'success', '2026-12-13 03:35:46'),
(2193, 1, 'evidence_accessed', 'event_evidence', '928', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, NULL, 'success', '2026-12-13 03:35:46'),
(2194, 1, 'job_created', 'analysis_job', '22', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, '{\"source_type\":\"recorded_video\",\"correlation_id\":\"4fa93ecc-29d2-4037-80a9-1000b375008b\",\"remote_status\":\"QUEUED\"}', 'success', '2026-12-13 03:36:04'),
(2195, NULL, 'job_processing', 'analysis_job', '22', '127.0.0.1', 'Symfony', NULL, '{\"file_size\":7513736,\"correlation_id\":\"4fa93ecc-29d2-4037-80a9-1000b375008b\"}', 'success', '2026-12-13 03:36:06'),
(2196, NULL, 'job_submitted', 'analysis_job', '22', '127.0.0.1', 'Symfony', NULL, '{\"correlation_id\":\"4fa93ecc-29d2-4037-80a9-1000b375008b\",\"file_size\":7513736}', 'success', '2026-12-13 03:36:06'),
(2197, 1, 'job_sync_no_remote', 'analysis_job', '22', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, '{\"reason\":\"No remote job to sync - job never submitted to AI service (status: processing, remote_status: SUBMITTED, correlation: 4fa93ecc-29d2-4037-80a9-1000b375008b)\",\"status\":\"processing\",\"remote_status\":\"SUBMITTED\"}', 'failure', '2026-12-13 03:36:20'),
(2198, NULL, 'job_remote_created', 'analysis_job', '22', '127.0.0.1', 'Symfony', NULL, '{\"remote_job_id\":\"9ac762b6-8531-45cd-9184-42d8d29a426b\",\"remote_status\":\"completed\",\"correlation_id\":\"4fa93ecc-29d2-4037-80a9-1000b375008b\"}', 'success', '2026-12-13 03:36:27'),
(2199, NULL, 'job_completed', 'analysis_job', '22', '127.0.0.1', 'Symfony', NULL, '{\"remote_job_id\":\"9ac762b6-8531-45cd-9184-42d8d29a426b\",\"events_imported\":12,\"events_received\":12,\"evidence_imported\":18,\"evidence_received\":18,\"metrics_imported\":1}', 'success', '2026-12-13 03:36:32'),
(2200, 1, 'report_viewed', 'analysis_job', '22', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, NULL, 'success', '2026-12-13 03:36:52'),
(2201, 1, 'evidence_accessed', 'event_evidence', '943', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, NULL, 'success', '2026-12-13 03:37:02'),
(2202, 1, 'evidence_accessed', 'event_evidence', '944', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, NULL, 'success', '2026-12-13 03:37:02'),
(2203, 1, 'evidence_accessed', 'event_evidence', '945', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, NULL, 'success', '2026-12-13 03:37:02'),
(2204, 1, 'evidence_accessed', 'event_evidence', '946', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, NULL, 'success', '2026-12-13 03:37:02'),
(2205, 1, 'evidence_accessed', 'event_evidence', '938', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, NULL, 'success', '2026-12-13 03:37:02'),
(2206, 1, 'evidence_accessed', 'event_evidence', '939', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, NULL, 'success', '2026-12-13 03:37:02'),
(2207, 1, 'evidence_accessed', 'event_evidence', '940', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, NULL, 'success', '2026-12-13 03:37:03'),
(2208, 1, 'evidence_accessed', 'event_evidence', '941', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, NULL, 'success', '2026-12-13 03:37:03'),
(2209, 1, 'evidence_accessed', 'event_evidence', '942', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, NULL, 'success', '2026-12-13 03:37:03'),
(2210, 1, 'evidence_accessed', 'event_evidence', '932', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, NULL, 'success', '2026-12-13 03:37:03'),
(2211, 1, 'evidence_accessed', 'event_evidence', '933', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, NULL, 'success', '2026-12-13 03:37:03'),
(2212, 1, 'evidence_accessed', 'event_evidence', '934', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, NULL, 'success', '2026-12-13 03:37:03'),
(2213, 1, 'evidence_accessed', 'event_evidence', '943', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, NULL, 'success', '2026-12-13 03:37:08'),
(2214, 1, 'evidence_accessed', 'event_evidence', '932', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, NULL, 'success', '2026-12-13 03:37:23'),
(2215, 1, 'evidence_accessed', 'event_evidence', '935', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, NULL, 'success', '2026-12-13 03:37:28'),
(2216, 1, 'evidence_accessed', 'event_evidence', '936', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, NULL, 'success', '2026-12-13 03:37:28'),
(2217, 1, 'evidence_accessed', 'event_evidence', '937', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, NULL, 'success', '2026-12-13 03:37:28'),
(2218, 1, 'evidence_accessed', 'event_evidence', '929', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, NULL, 'success', '2026-12-13 03:37:28'),
(2219, 1, 'evidence_accessed', 'event_evidence', '930', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, NULL, 'success', '2026-12-13 03:37:28'),
(2220, 1, 'evidence_accessed', 'event_evidence', '931', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, NULL, 'success', '2026-12-13 03:37:28'),
(2221, 1, 'video_delete_blocked', 'video_asset', '6', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, '{\"reason\":\"linked_jobs_exist\",\"linked_count\":1}', 'failure', '2026-12-13 03:38:25'),
(2222, 1, 'video_delete_blocked', 'video_asset', '5', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, '{\"reason\":\"linked_jobs_exist\",\"linked_count\":1}', 'failure', '2026-12-13 03:38:28'),
(2223, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-13 03:46:11'),
(2224, 1, 'videoasset.force_delete', 'videoasset', '4', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, '{\"reason\":\"video assets with analysis history are retained; permanent deletion is restricted\",\"permanent\":false,\"bulk\":true}', 'failure', '2026-12-13 03:47:54'),
(2225, 1, 'live_start', 'exam_session', '1', '127.0.0.1', 'Python-urllib/3.14', NULL, '{\"session_id\":\"01872a1c-5dcb-4ff5-a53a-cc7c147d4490\",\"correlation_id\":\"e6a480e4-cf72-45bf-96d6-979323b79eae\"}', 'success', '2026-12-13 05:25:05'),
(2226, 1, 'live_job_synced', 'analysis_job', '23', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, '{\"frames_captured\":975,\"frames_processed\":974,\"events_imported\":0}', 'success', '2026-12-13 05:26:27'),
(2227, 1, 'live_job_synced', 'analysis_job', '23', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, '{\"frames_captured\":1048,\"frames_processed\":1047,\"events_imported\":0}', 'success', '2026-12-13 05:26:32'),
(2228, 1, 'report_viewed', 'analysis_job', '23', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:26:41'),
(2229, 1, 'live_stop', 'exam_session', '01872a1c-5dcb-4ff5-a53a-cc7c147d4490', '127.0.0.1', 'Python-urllib/3.14', NULL, '{\"correlation_id\":\"ee951c7d-d8f8-4568-8c03-cfc4a8d6d0a0\"}', 'success', '2026-12-13 05:27:51'),
(2230, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Python-urllib/3.14', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-13 05:27:52'),
(2231, 1, 'live_start', 'exam_session', '1', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, '{\"session_id\":\"f4ea3801-c802-43b9-9ee4-b8a4b0423f2f\",\"correlation_id\":\"9c705435-ea2f-44b7-8a6a-86c950977d74\"}', 'success', '2026-12-13 05:28:04'),
(2232, 1, 'live_stop', 'exam_session', 'f4ea3801-c802-43b9-9ee4-b8a4b0423f2f', '127.0.0.1', 'Python-urllib/3.14', NULL, '{\"correlation_id\":\"dc077996-f315-405f-b203-6e35d0642fda\"}', 'success', '2026-12-13 05:30:25'),
(2233, 1, 'job_deleted', 'analysis_job', '24', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"soft_deleted\":true}', 'success', '2026-12-13 05:30:57'),
(2234, 1, 'job_deleted', 'analysis_job', '23', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"soft_deleted\":true}', 'success', '2026-12-13 05:31:00'),
(2235, 1, 'job_deleted', 'analysis_job', '18', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"soft_deleted\":true}', 'success', '2026-12-13 05:31:03'),
(2236, 1, 'job_deleted', 'analysis_job', '19', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"soft_deleted\":true}', 'success', '2026-12-13 05:31:05'),
(2237, 1, 'job_deleted', 'analysis_job', '22', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"soft_deleted\":true}', 'success', '2026-12-13 05:31:07'),
(2238, 1, 'video_deleted', 'video_asset', '5', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"filename\":\"student-exam.mp4\"}', 'success', '2026-12-13 05:31:11'),
(2239, 1, 'video_deleted', 'video_asset', '6', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"filename\":\"classroom-e2e-test.mp4\"}', 'success', '2026-12-13 05:31:13'),
(2240, 1, 'video_deleted', 'video_asset', '7', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"filename\":\"student-exam.mp4\"}', 'success', '2026-12-13 05:31:15'),
(2241, 1, 'detection_event.delete', 'detection_event', '912', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"event_type\":\"S3\"}', 'success', '2026-12-13 05:31:23'),
(2242, 1, 'detection_event.delete', 'detection_event', '913', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"event_type\":\"S3\"}', 'success', '2026-12-13 05:31:23'),
(2243, 1, 'detection_event.delete', 'detection_event', '914', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"event_type\":\"D3\"}', 'success', '2026-12-13 05:31:23'),
(2244, 1, 'detection_event.delete', 'detection_event', '915', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"event_type\":\"D3\"}', 'success', '2026-12-13 05:31:23'),
(2245, 1, 'detection_event.delete', 'detection_event', '916', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"event_type\":\"D3\"}', 'success', '2026-12-13 05:31:23'),
(2246, 1, 'detection_event.delete', 'detection_event', '917', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"event_type\":\"D3\"}', 'success', '2026-12-13 05:31:23'),
(2247, 1, 'detection_event.delete', 'detection_event', '918', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"event_type\":\"D3\"}', 'success', '2026-12-13 05:31:23'),
(2248, 1, 'detection_event.delete', 'detection_event', '919', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"event_type\":\"D3\"}', 'success', '2026-12-13 05:31:23'),
(2249, 1, 'detection_event.delete', 'detection_event', '920', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"event_type\":\"S3\"}', 'success', '2026-12-13 05:31:23'),
(2250, 1, 'detection_event.delete', 'detection_event', '921', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"event_type\":\"S3\"}', 'success', '2026-12-13 05:31:23'),
(2251, 1, 'detection_event.delete', 'detection_event', '922', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"event_type\":\"S3\"}', 'success', '2026-12-13 05:31:23'),
(2252, 1, 'detection_event.delete', 'detection_event', '923', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"event_type\":\"S3\"}', 'success', '2026-12-13 05:31:23'),
(2253, 1, 'detection_event.delete', 'detection_event', '924', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"event_type\":\"S3\"}', 'success', '2026-12-13 05:31:23'),
(2254, 1, 'detection_event.delete', 'detection_event', '925', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"event_type\":\"S3\"}', 'success', '2026-12-13 05:31:23'),
(2255, 1, 'evidence_accessed', 'event_evidence', '943', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:31'),
(2256, 1, 'evidence_accessed', 'event_evidence', '944', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:31');
INSERT INTO `audit_logs` (`id`, `actor_id`, `action`, `target_type`, `target_id`, `ip_address`, `user_agent`, `correlation_id`, `metadata`, `result`, `created_at`) VALUES
(2257, 1, 'evidence_accessed', 'event_evidence', '945', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:31'),
(2258, 1, 'evidence_accessed', 'event_evidence', '946', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:32'),
(2259, 1, 'evidence_accessed', 'event_evidence', '938', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:32'),
(2260, 1, 'evidence_accessed', 'event_evidence', '939', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:32'),
(2261, 1, 'evidence_accessed', 'event_evidence', '940', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:32'),
(2262, 1, 'evidence_accessed', 'event_evidence', '941', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:32'),
(2263, 1, 'evidence_accessed', 'event_evidence', '942', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:32'),
(2264, 1, 'evidence_accessed', 'event_evidence', '932', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:32'),
(2265, 1, 'evidence_accessed', 'event_evidence', '933', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:32'),
(2266, 1, 'evidence_accessed', 'event_evidence', '934', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:32'),
(2267, 1, 'event_evidence.delete', 'event_evidence', '943', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:35'),
(2268, 1, 'event_evidence.delete', 'event_evidence', '944', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:35'),
(2269, 1, 'event_evidence.delete', 'event_evidence', '945', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:35'),
(2270, 1, 'event_evidence.delete', 'event_evidence', '946', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:35'),
(2271, 1, 'event_evidence.delete', 'event_evidence', '938', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:35'),
(2272, 1, 'event_evidence.delete', 'event_evidence', '939', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:35'),
(2273, 1, 'event_evidence.delete', 'event_evidence', '940', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:35'),
(2274, 1, 'event_evidence.delete', 'event_evidence', '941', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:35'),
(2275, 1, 'event_evidence.delete', 'event_evidence', '942', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:35'),
(2276, 1, 'event_evidence.delete', 'event_evidence', '932', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:35'),
(2277, 1, 'event_evidence.delete', 'event_evidence', '933', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:35'),
(2278, 1, 'event_evidence.delete', 'event_evidence', '934', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:35'),
(2279, 1, 'evidence_accessed', 'event_evidence', '935', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:35'),
(2280, 1, 'evidence_accessed', 'event_evidence', '936', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:35'),
(2281, 1, 'evidence_accessed', 'event_evidence', '937', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:35'),
(2282, 1, 'evidence_accessed', 'event_evidence', '929', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:35'),
(2283, 1, 'evidence_accessed', 'event_evidence', '930', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:35'),
(2284, 1, 'evidence_accessed', 'event_evidence', '931', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:35'),
(2285, 1, 'evidence_accessed', 'event_evidence', '925', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:35'),
(2286, 1, 'evidence_accessed', 'event_evidence', '926', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:35'),
(2287, 1, 'evidence_accessed', 'event_evidence', '927', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:35'),
(2288, 1, 'evidence_accessed', 'event_evidence', '928', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:36'),
(2289, 1, 'event_evidence.delete', 'event_evidence', '935', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:38'),
(2290, 1, 'event_evidence.delete', 'event_evidence', '936', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:38'),
(2291, 1, 'event_evidence.delete', 'event_evidence', '937', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:38'),
(2292, 1, 'event_evidence.delete', 'event_evidence', '929', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:38'),
(2293, 1, 'event_evidence.delete', 'event_evidence', '930', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:38'),
(2294, 1, 'event_evidence.delete', 'event_evidence', '931', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:38'),
(2295, 1, 'event_evidence.delete', 'event_evidence', '925', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:38'),
(2296, 1, 'event_evidence.delete', 'event_evidence', '926', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:38'),
(2297, 1, 'event_evidence.delete', 'event_evidence', '927', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:38'),
(2298, 1, 'event_evidence.delete', 'event_evidence', '928', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, NULL, 'success', '2026-12-13 05:31:38'),
(2299, 1, 'analysisjob.force_delete', 'analysisjob', '23', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"reason\":\"analysis jobs, their events, evidence and review decisions are retained\",\"permanent\":false,\"bulk\":true}', 'failure', '2026-12-13 05:32:18'),
(2300, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-13 05:32:25'),
(2301, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Python-urllib/3.14', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-13 05:41:16'),
(2302, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Python-urllib/3.14', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-13 05:41:30'),
(2303, 1, 'live_start', 'exam_session', '1', '127.0.0.1', 'Python-urllib/3.14', NULL, '{\"session_id\":\"faecbbed-ddc4-40c2-84c0-d2c31ba12291\",\"correlation_id\":\"917cdb19-1912-4e69-a071-8882783fbb33\"}', 'success', '2026-12-13 05:43:40'),
(2304, 1, 'live_stop', 'exam_session', 'faecbbed-ddc4-40c2-84c0-d2c31ba12291', '127.0.0.1', 'Python-urllib/3.14', NULL, '{\"correlation_id\":\"73644bce-9761-4124-8f27-e8eed52f42ca\"}', 'success', '2026-12-13 05:43:48'),
(2305, 1, 'live_start', 'exam_session', '1', '127.0.0.1', 'Python-urllib/3.14', NULL, '{\"session_id\":\"dd5aae19-b1f8-49ce-a8f2-6ca3b6f8a279\",\"correlation_id\":\"70905e8f-a978-4d36-b619-19cb5e00a9b6\"}', 'success', '2026-12-13 05:43:49'),
(2306, 1, 'live_stop', 'exam_session', 'dd5aae19-b1f8-49ce-a8f2-6ca3b6f8a279', '127.0.0.1', 'Python-urllib/3.14', NULL, '{\"correlation_id\":\"b91aa86f-c416-4c6b-bff5-105a4b9dc4a5\"}', 'success', '2026-12-13 05:43:54'),
(2307, 1, 'report_index_viewed', 'analysis_job', NULL, '127.0.0.1', 'Python-urllib/3.14', NULL, '{\"status_filter\":null,\"source_type_filter\":null,\"has_search\":false}', 'success', '2026-12-13 05:44:50'),
(2308, 1, 'job_deleted', 'analysis_job', '25', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"soft_deleted\":true}', 'success', '2026-12-13 05:48:17'),
(2309, 1, 'job_deleted', 'analysis_job', '26', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"soft_deleted\":true}', 'success', '2026-12-13 05:48:19'),
(2310, 1, 'analysisjob.force_delete', 'analysisjob', '26', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"reason\":\"analysis jobs, their events, evidence and review decisions are retained\",\"permanent\":false,\"bulk\":true}', 'failure', '2026-12-13 05:48:35'),
(2311, 1, 'analysisjob.force_delete', 'analysisjob', '25', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', NULL, '{\"reason\":\"analysis jobs, their events, evidence and review decisions are retained\",\"permanent\":false,\"bulk\":true}', 'failure', '2026-12-13 05:48:35'),
(2312, 1, 'live_start', 'exam_session', '1', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, '{\"session_id\":\"f1e67cd5-3c55-4570-b931-1b6ad0924d62\",\"correlation_id\":\"e5107685-dfa2-41c9-971b-19e13c9e4509\"}', 'success', '2026-12-13 06:10:48'),
(2313, 1, 'live_stop', 'exam_session', 'f1e67cd5-3c55-4570-b931-1b6ad0924d62', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, '{\"correlation_id\":\"37d0289a-3235-424a-9a63-d0a07260e443\"}', 'success', '2026-12-13 06:11:11'),
(2314, 1, 'live_start', 'exam_session', '1', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, '{\"session_id\":\"bd63715f-fa64-426d-a195-8046bb61442c\",\"correlation_id\":\"99c1609b-b1a9-49f0-bbfb-07e0745cdf14\"}', 'success', '2026-12-13 06:11:29'),
(2315, 1, 'live_stop', 'exam_session', 'bd63715f-fa64-426d-a195-8046bb61442c', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, '{\"correlation_id\":\"dfae1bea-671a-4f4a-9a83-ca7d77d05336\"}', 'success', '2026-12-13 06:11:44'),
(2316, 1, 'live_start', 'exam_session', '1', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, '{\"session_id\":\"8fb22966-c794-4dc6-94f6-d44a0931e507\",\"correlation_id\":\"468baff0-c47c-481d-a9f4-432a36ac7764\"}', 'success', '2026-12-13 06:12:54'),
(2317, 1, 'live_stop', 'exam_session', '8fb22966-c794-4dc6-94f6-d44a0931e507', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.149.1 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', NULL, '{\"correlation_id\":\"0c07d4e3-d2e8-445f-95ae-79362ca9dac1\"}', 'success', '2026-12-13 06:13:26'),
(2318, 1, 'live_start', 'exam_session', '1', '127.0.0.1', '', NULL, '{\"session_id\":\"24be1f9f-024c-4512-87e8-b46c8a5ca708\",\"correlation_id\":\"7cabac86-f08a-4108-940b-088c40214f6f\"}', 'success', '2026-12-13 08:08:03'),
(2319, 1, 'live_stop', 'exam_session', '24be1f9f-024c-4512-87e8-b46c8a5ca708', '127.0.0.1', '', NULL, '{\"correlation_id\":\"232fd51e-fa8c-4864-b871-1a5829ae8172\"}', 'success', '2026-12-13 08:13:57'),
(2320, 1, 'live_start', 'exam_session', '1', '127.0.0.1', 'runtime-validation/1.0', NULL, '{\"session_id\":\"93bad968-1e21-4cba-85ac-021b56edfc33\",\"correlation_id\":\"d896fe33-f594-426e-9673-52aa54b9f60a\"}', 'success', '2026-12-13 09:00:03'),
(2321, 1, 'live_stop', 'exam_session', '93bad968-1e21-4cba-85ac-021b56edfc33', '127.0.0.1', 'runtime-validation/1.0', NULL, '{\"correlation_id\":\"86dd9e22-b8bb-4ba5-8de7-26b9a7348a5c\"}', 'success', '2026-12-13 09:00:16'),
(2322, 1, 'live_start', 'exam_session', '1', '127.0.0.1', 'runtime-validation/1.0', NULL, '{\"session_id\":\"8f35cbc7-016d-4420-91c0-3341ae27a516\",\"correlation_id\":\"a23148e2-8343-474b-8078-0b9f3657ef9f\"}', 'success', '2026-12-13 09:00:16'),
(2323, 1, 'live_stop', 'exam_session', '8f35cbc7-016d-4420-91c0-3341ae27a516', '127.0.0.1', 'runtime-validation/1.0', NULL, '{\"correlation_id\":\"55bcfb67-36bd-4fa3-a071-4eb1f014c597\"}', 'success', '2026-12-13 09:00:20'),
(2324, 1, 'live_start', 'exam_session', '1', '127.0.0.1', 'python-requests/2.34.2', NULL, '{\"session_id\":\"854026f6-3cb3-4e3b-8324-c6756908698f\",\"correlation_id\":\"8c07079d-09bf-4a23-b83b-5eac3c428d6d\"}', 'success', '2026-12-13 09:35:14'),
(2325, 1, 'live_stop', 'exam_session', '854026f6-3cb3-4e3b-8324-c6756908698f', '127.0.0.1', 'python-requests/2.34.2', NULL, '{\"correlation_id\":\"f0aa9804-54f3-4455-98fe-6331738c1a7f\"}', 'success', '2026-12-13 09:35:17'),
(2326, 1, 'video_file_recovered', 'video_asset', '6', '127.0.0.1', 'python-requests/2.34.2', NULL, '{\"checksum_verified\":true,\"checksum_previously_absent\":false,\"was_trashed\":true,\"linked_jobs_including_trashed\":1,\"size_bytes\":1249873}', 'success', '2026-12-13 09:35:41'),
(2327, 1, 'video_file_recovered', 'video_asset', '7', '127.0.0.1', 'python-requests/2.34.2', NULL, '{\"checksum_verified\":true,\"checksum_previously_absent\":false,\"was_trashed\":true,\"linked_jobs_including_trashed\":1,\"size_bytes\":7513736}', 'success', '2026-12-13 09:35:43'),
(2328, 1, 'video_file_recovered', 'video_asset', '5', '127.0.0.1', 'python-requests/2.34.2', NULL, '{\"checksum_verified\":false,\"checksum_previously_absent\":true,\"was_trashed\":true,\"linked_jobs_including_trashed\":1,\"size_bytes\":7513736}', 'success', '2026-12-13 09:35:44'),
(2329, 1, 'video_file_recovered', 'video_asset', '4', '127.0.0.1', 'python-requests/2.34.2', NULL, '{\"checksum_verified\":false,\"checksum_previously_absent\":true,\"was_trashed\":true,\"linked_jobs_including_trashed\":0,\"size_bytes\":7513736}', 'success', '2026-12-13 09:35:46'),
(2330, 1, 'job_created', 'analysis_job', '34', '127.0.0.1', 'python-requests/2.34.2', NULL, '{\"source_type\":\"recorded_video\",\"correlation_id\":\"b7564a3f-e50c-47ce-bdb2-571dc1497b0d\",\"remote_status\":\"QUEUED\"}', 'success', '2026-12-13 09:35:48'),
(2331, NULL, 'job_processing', 'analysis_job', '34', '127.0.0.1', 'Symfony', NULL, '{\"file_size\":1249873,\"correlation_id\":\"b7564a3f-e50c-47ce-bdb2-571dc1497b0d\"}', 'success', '2026-12-13 09:35:49'),
(2332, NULL, 'job_submitting', 'analysis_job', '34', '127.0.0.1', 'Symfony', NULL, '{\"correlation_id\":\"b7564a3f-e50c-47ce-bdb2-571dc1497b0d\",\"file_size\":1249873}', 'success', '2026-12-13 09:35:49'),
(2333, NULL, 'job_remote_created', 'analysis_job', '34', '127.0.0.1', 'Symfony', NULL, '{\"remote_job_id\":\"1a4a9f72-84c8-49fa-887e-fc3f9856e3ab\",\"remote_status\":\"queued\",\"correlation_id\":\"b7564a3f-e50c-47ce-bdb2-571dc1497b0d\"}', 'success', '2026-12-13 09:35:49'),
(2334, NULL, 'job_completed', 'analysis_job', '34', '127.0.0.1', 'Symfony', NULL, '{\"remote_job_id\":\"1a4a9f72-84c8-49fa-887e-fc3f9856e3ab\",\"events_imported\":9,\"events_received\":9,\"evidence_imported\":9,\"evidence_received\":9,\"metrics_imported\":1}', 'success', '2026-12-13 09:36:10'),
(2335, 1, 'report_viewed', 'analysis_job', '34', '127.0.0.1', 'python-requests/2.34.2', NULL, NULL, 'success', '2026-12-13 09:36:12');

-- --------------------------------------------------------

--
-- Table structure for table `cache`
--

CREATE TABLE `cache` (
  `key` varchar(255) NOT NULL,
  `value` mediumtext NOT NULL,
  `expiration` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `cache`
--

INSERT INTO `cache` (`key`, `value`, `expiration`) VALUES
('real-time-exam-surveillance-using-computer-vision-and-behavioral-analysis-cache-login_ip:12ca17b49af2289436f303e0166030a21e525d266e209267433801a8fd4071a0', 'a:3:{s:5:\"count\";i:1;s:5:\"first\";i:1796876849;s:4:\"last\";i:1796876849;}', 1796877749);

-- --------------------------------------------------------

--
-- Table structure for table `cache_locks`
--

CREATE TABLE `cache_locks` (
  `key` varchar(255) NOT NULL,
  `owner` varchar(255) NOT NULL,
  `expiration` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `camera_sources`
--

CREATE TABLE `camera_sources` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `exam_session_id` bigint(20) UNSIGNED DEFAULT NULL,
  `name` varchar(200) NOT NULL,
  `source_type` enum('webcam','rtsp','http','video_file','test_source') NOT NULL,
  `identifier` varchar(500) NOT NULL,
  `credentials_encrypted` text DEFAULT NULL,
  `status` enum('inactive','testing','connected','failed') NOT NULL DEFAULT 'inactive',
  `last_tested_at` datetime DEFAULT NULL,
  `created_by` bigint(20) UNSIGNED NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `camera_sources`
--

INSERT INTO `camera_sources` (`id`, `exam_session_id`, `name`, `source_type`, `identifier`, `credentials_encrypted`, `status`, `last_tested_at`, `created_by`, `created_at`, `updated_at`, `deleted_at`) VALUES
(3, NULL, 'Office Camera', 'rtsp', 'rtsp://<username>:<password>@<camera_ip>:554/cam/realmonitor?channel=1&subtype=<0_or_1>', NULL, 'inactive', NULL, 1, '2026-09-22 02:34:33', '2026-09-22 02:34:33', NULL),
(4, 1, 'Local Camera', 'webcam', '0', NULL, 'inactive', NULL, 1, '2026-12-09 23:09:31', '2026-12-09 23:09:31', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `detection_events`
--

CREATE TABLE `detection_events` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `exam_session_id` bigint(20) UNSIGNED NOT NULL,
  `analysis_job_id` bigint(20) UNSIGNED NOT NULL,
  `remote_event_id` varchar(64) DEFAULT NULL,
  `incident_group_id` bigint(20) UNSIGNED DEFAULT NULL,
  `model_version_id` bigint(20) UNSIGNED NOT NULL,
  `source_type` enum('recorded_video','live_stream','webcam','test_source') NOT NULL,
  `temporary_track_id` int(11) NOT NULL,
  `event_type` enum('D1','D2','D3','B1','B2','B3','B4','B5','S1','S2','S3') NOT NULL,
  `event_status` enum('active','ended') NOT NULL DEFAULT 'active',
  `started_at_frame` int(11) DEFAULT NULL,
  `ended_at_frame` int(11) DEFAULT NULL,
  `trigger_frame_number` int(11) DEFAULT NULL,
  `trigger_sha256` varchar(64) DEFAULT NULL,
  `trigger_timestamp` double DEFAULT NULL,
  `last_detection_frame_number` int(11) DEFAULT NULL,
  `last_detected_sha256` varchar(64) DEFAULT NULL,
  `last_detection_timestamp` double DEFAULT NULL,
  `last_detection_bbox_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`last_detection_bbox_json`)),
  `absence_processed_frames` int(11) DEFAULT NULL,
  `absence_source_frames_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`absence_source_frames_json`)),
  `bbox_format` varchar(10) NOT NULL DEFAULT 'xyxy',
  `processed_frame_width` int(11) NOT NULL DEFAULT 640,
  `processed_frame_height` int(11) NOT NULL DEFAULT 360,
  `source_frame_width` int(11) NOT NULL DEFAULT 64,
  `source_frame_height` int(11) NOT NULL DEFAULT 48,
  `temporal_status` varchar(30) NOT NULL DEFAULT 'ok',
  `evidence_integrity_status` varchar(20) NOT NULL DEFAULT 'not_verified',
  `evidence_completeness_status` varchar(20) NOT NULL DEFAULT 'complete',
  `missing_frame_reason` varchar(30) DEFAULT NULL,
  `suppressed_duplicate_count` int(11) NOT NULL DEFAULT 0,
  `track_generation` int(11) NOT NULL DEFAULT 1,
  `association_confidence` double DEFAULT NULL,
  `reassociation_reason` varchar(50) DEFAULT NULL,
  `started_at_seconds` double DEFAULT NULL,
  `ended_at_seconds` double DEFAULT NULL,
  `confidence` double DEFAULT NULL,
  `rule_score` double DEFAULT NULL,
  `evidence_available` tinyint(1) NOT NULL DEFAULT 0,
  `review_status` enum('pending','confirmed_suspicious','dismissed_normal','needs_further_review') NOT NULL DEFAULT 'pending',
  `reviewed_by` bigint(20) UNSIGNED DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `archived_at` timestamp NULL DEFAULT NULL,
  `reviewer_note` varchar(500) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `evidence_quality` enum('high','medium','low','insufficient') DEFAULT NULL,
  `review_priority` enum('high','medium','low') DEFAULT NULL,
  `priority_reasons` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`priority_reasons`)),
  `grouping_config_version` varchar(50) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `detection_events`
--

INSERT INTO `detection_events` (`id`, `exam_session_id`, `analysis_job_id`, `remote_event_id`, `incident_group_id`, `model_version_id`, `source_type`, `temporary_track_id`, `event_type`, `event_status`, `started_at_frame`, `ended_at_frame`, `trigger_frame_number`, `trigger_sha256`, `trigger_timestamp`, `last_detection_frame_number`, `last_detected_sha256`, `last_detection_timestamp`, `last_detection_bbox_json`, `absence_processed_frames`, `absence_source_frames_json`, `bbox_format`, `processed_frame_width`, `processed_frame_height`, `source_frame_width`, `source_frame_height`, `temporal_status`, `evidence_integrity_status`, `evidence_completeness_status`, `missing_frame_reason`, `suppressed_duplicate_count`, `track_generation`, `association_confidence`, `reassociation_reason`, `started_at_seconds`, `ended_at_seconds`, `confidence`, `rule_score`, `evidence_available`, `review_status`, `reviewed_by`, `reviewed_at`, `archived_at`, `reviewer_note`, `created_at`, `updated_at`, `deleted_at`, `evidence_quality`, `review_priority`, `priority_reasons`, `grouping_config_version`) VALUES
(912, 1, 19, '9b0cc432-83d8-4bf0-8a5e-c5f4f8f42d26', 28, 1, 'recorded_video', 1, 'S3', 'active', 42, 57, 57, NULL, 1.9, 42, NULL, 1.4, NULL, 5, NULL, 'xyxy', 640, 360, 64, 48, 'ok', 'not_verified', 'complete', NULL, 0, 1, NULL, NULL, 1.4, 1.9, NULL, NULL, 1, 'needs_further_review', 1, '2026-12-10 03:52:31', NULL, 'Cheated', '2026-12-09 21:38:23', '2026-12-12 23:31:23', '2026-12-12 23:31:23', 'low', 'low', '[\"diagnostic_tracking_state\"]', 'incident-grouping-v1'),
(913, 1, 19, '7f2df2ee-fe75-4a97-af6e-677738c81d60', 29, 1, 'recorded_video', 2, 'S3', 'active', 78, 93, 93, NULL, 3.1, 78, NULL, 2.6, NULL, 5, NULL, 'xyxy', 640, 360, 64, 48, 'ok', 'not_verified', 'complete', NULL, 0, 1, NULL, NULL, 2.6, 3.1, NULL, NULL, 1, 'pending', NULL, NULL, NULL, NULL, '2026-12-09 21:38:23', '2026-12-12 23:31:23', '2026-12-12 23:31:23', 'low', 'low', '[\"diagnostic_tracking_state\"]', 'incident-grouping-v1'),
(914, 1, 22, 'f278c978-4650-4149-8aac-5562cb45728f', 30, 1, 'recorded_video', 1, 'D3', 'active', 0, 0, 0, NULL, 0, NULL, NULL, NULL, NULL, NULL, NULL, 'xyxy', 640, 360, 64, 48, 'ok', 'not_verified', 'complete', NULL, 0, 1, NULL, NULL, 0, 0, 0.82764439582825, NULL, 1, 'pending', NULL, NULL, NULL, NULL, '2026-12-12 21:36:29', '2026-12-12 23:31:23', '2026-12-12 23:31:23', 'medium', 'low', '[\"informational_scene_observation\"]', 'incident-grouping-v1'),
(915, 1, 22, '645caa4a-bfda-411f-b9ff-27e4575a3672', 30, 1, 'recorded_video', 1, 'D3', 'active', 123, 123, 123, NULL, 4.1, NULL, NULL, NULL, NULL, NULL, NULL, 'xyxy', 640, 360, 64, 48, 'ok', 'not_verified', 'complete', NULL, 0, 1, NULL, NULL, 4.1, 4.1, 0.72492371996244, NULL, 1, 'pending', NULL, NULL, NULL, NULL, '2026-12-12 21:36:29', '2026-12-12 23:31:23', '2026-12-12 23:31:23', 'medium', 'low', '[\"informational_scene_observation\"]', 'incident-grouping-v1'),
(916, 1, 22, 'f5076c75-4a10-4711-87d1-45a94f6cf3a3', 30, 1, 'recorded_video', 1, 'D3', 'active', 213, 213, 213, NULL, 7.1, NULL, NULL, NULL, NULL, NULL, NULL, 'xyxy', 640, 360, 64, 48, 'ok', 'not_verified', 'complete', NULL, 0, 1, NULL, NULL, 7.1, 7.1, 0.84670870304108, NULL, 1, 'pending', NULL, NULL, NULL, NULL, '2026-12-12 21:36:29', '2026-12-12 23:31:23', '2026-12-12 23:31:23', 'medium', 'low', '[\"informational_scene_observation\"]', 'incident-grouping-v1'),
(917, 1, 22, 'c9533faa-3e09-4c4b-b1b2-afa75c5eb6dd', 30, 1, 'recorded_video', 1, 'D3', 'active', 384, 384, 384, NULL, 12.8, NULL, NULL, NULL, NULL, NULL, NULL, 'xyxy', 640, 360, 64, 48, 'ok', 'not_verified', 'complete', NULL, 0, 1, NULL, NULL, 12.8, 12.8, 0.70332436263561, NULL, 1, 'pending', NULL, NULL, NULL, NULL, '2026-12-12 21:36:29', '2026-12-12 23:31:23', '2026-12-12 23:31:23', 'medium', 'low', '[\"informational_scene_observation\"]', 'incident-grouping-v1'),
(918, 1, 22, '2af1eb43-f687-4604-8f4f-d2d507e3b4bf', 30, 1, 'recorded_video', 1, 'D3', 'active', 474, 474, 474, NULL, 15.8, NULL, NULL, NULL, NULL, NULL, NULL, 'xyxy', 640, 360, 64, 48, 'ok', 'not_verified', 'complete', NULL, 0, 1, NULL, NULL, 15.8, 15.8, 0.84790772199631, NULL, 1, 'pending', NULL, NULL, NULL, NULL, '2026-12-12 21:36:30', '2026-12-12 23:31:23', '2026-12-12 23:31:23', 'medium', 'low', '[\"informational_scene_observation\"]', 'incident-grouping-v1'),
(919, 1, 22, '9a05b584-ce7d-49c6-935d-145c34b9b719', 30, 1, 'recorded_video', 1, 'D3', 'active', 651, 651, 651, NULL, 21.7, NULL, NULL, NULL, NULL, NULL, NULL, 'xyxy', 640, 360, 64, 48, 'ok', 'not_verified', 'complete', NULL, 0, 1, NULL, NULL, 21.7, 21.7, 0.86943982541561, NULL, 1, 'pending', NULL, NULL, NULL, NULL, '2026-12-12 21:36:30', '2026-12-12 23:31:23', '2026-12-12 23:31:23', 'medium', 'low', '[\"informational_scene_observation\"]', 'incident-grouping-v1'),
(920, 1, 22, '90bea785-ba2c-43a8-9eb8-5c27c6109a4a', 31, 1, 'recorded_video', 6, 'S3', 'active', 123, 138, 138, NULL, 4.6, 123, NULL, 4.1, NULL, 5, NULL, 'xyxy', 640, 360, 64, 48, 'ok', 'not_verified', 'complete', NULL, 0, 1, NULL, NULL, 4.1, 4.6, NULL, NULL, 1, 'pending', NULL, NULL, NULL, NULL, '2026-12-12 21:36:30', '2026-12-12 23:31:23', '2026-12-12 23:31:23', 'low', 'low', '[\"diagnostic_tracking_state\"]', 'incident-grouping-v1'),
(921, 1, 22, 'e3fa4a8a-8c5d-4335-8b0b-7b0fc0be6174', 32, 1, 'recorded_video', 5, 'S3', 'active', 126, 141, 141, NULL, 4.7, 126, NULL, 4.2, NULL, 5, NULL, 'xyxy', 640, 360, 64, 48, 'ok', 'not_verified', 'complete', NULL, 0, 1, NULL, NULL, 4.2, 4.7, NULL, NULL, 1, 'pending', NULL, NULL, NULL, NULL, '2026-12-12 21:36:30', '2026-12-12 23:31:23', '2026-12-12 23:31:23', 'low', 'low', '[\"diagnostic_tracking_state\"]', 'incident-grouping-v1'),
(922, 1, 22, '09e04cc3-f788-4da5-a173-97d49b0accfd', 33, 1, 'recorded_video', 8, 'S3', 'active', 198, 213, 213, NULL, 7.1, 198, NULL, 6.6, NULL, 5, NULL, 'xyxy', 640, 360, 64, 48, 'ok', 'not_verified', 'complete', NULL, 0, 2, NULL, NULL, 6.6, 7.1, NULL, NULL, 1, 'pending', NULL, NULL, NULL, NULL, '2026-12-12 21:36:31', '2026-12-12 23:31:23', '2026-12-12 23:31:23', 'low', 'low', '[\"diagnostic_tracking_state\"]', 'incident-grouping-v1'),
(923, 1, 22, 'd744f20c-7bc1-4e7b-86cb-210b02594a73', 34, 1, 'recorded_video', 7, 'S3', 'active', 384, 399, 399, NULL, 13.3, 384, NULL, 12.8, NULL, 5, NULL, 'xyxy', 640, 360, 64, 48, 'ok', 'not_verified', 'complete', NULL, 0, 2, NULL, NULL, 12.8, 13.3, NULL, NULL, 1, 'pending', NULL, NULL, NULL, NULL, '2026-12-12 21:36:31', '2026-12-12 23:31:23', '2026-12-12 23:31:23', 'low', 'low', '[\"diagnostic_tracking_state\"]', 'incident-grouping-v1'),
(924, 1, 22, 'afa7befa-c168-46bd-88ed-ab203b9e803c', 35, 1, 'recorded_video', 9, 'S3', 'active', 384, 399, 399, NULL, 13.3, 384, NULL, 12.8, NULL, 5, NULL, 'xyxy', 640, 360, 64, 48, 'ok', 'not_verified', 'complete', NULL, 0, 1, NULL, NULL, 12.8, 13.3, NULL, NULL, 1, 'pending', NULL, NULL, NULL, NULL, '2026-12-12 21:36:31', '2026-12-12 23:31:23', '2026-12-12 23:31:23', 'low', 'low', '[\"diagnostic_tracking_state\"]', 'incident-grouping-v1'),
(925, 1, 22, '47096db1-37d0-410a-aa20-44bb98dafd64', 36, 1, 'recorded_video', 11, 'S3', 'active', 669, 684, 684, NULL, 22.8, 669, NULL, 22.3, NULL, 5, NULL, 'xyxy', 640, 360, 64, 48, 'ok', 'not_verified', 'complete', NULL, 0, 1, NULL, NULL, 22.3, 22.8, NULL, NULL, 1, 'pending', NULL, NULL, NULL, NULL, '2026-12-12 21:36:32', '2026-12-12 23:31:23', '2026-12-12 23:31:23', 'low', 'low', '[\"diagnostic_tracking_state\"]', 'incident-grouping-v1'),
(926, 1, 34, '5bc4de12-127b-4336-aaf9-c0ee32a53e33', 37, 1, 'recorded_video', 1, 'D3', 'active', 0, 0, 0, NULL, 0, NULL, NULL, NULL, NULL, NULL, NULL, 'xyxy', 640, 360, 64, 48, 'ok', 'not_verified', 'complete', NULL, 0, 1, NULL, NULL, 0, 0, 0.47687371571859, NULL, 1, 'pending', NULL, NULL, NULL, NULL, '2026-12-13 03:36:08', '2026-12-13 03:36:10', NULL, 'medium', 'low', '[\"informational_scene_observation\"]', 'incident-grouping-v1'),
(927, 1, 34, '8353dbb4-8783-474f-9d32-8a89549d9ebf', 37, 1, 'recorded_video', 1, 'D3', 'active', 90, 90, 90, NULL, 3, NULL, NULL, NULL, NULL, NULL, NULL, 'xyxy', 640, 360, 64, 48, 'ok', 'not_verified', 'complete', NULL, 0, 1, NULL, NULL, 3, 3, 0.57641209959984, NULL, 1, 'pending', NULL, NULL, NULL, NULL, '2026-12-13 03:36:08', '2026-12-13 03:36:10', NULL, 'medium', 'low', '[\"informational_scene_observation\"]', 'incident-grouping-v1'),
(928, 1, 34, 'f736e09e-f357-419e-b1d9-900dddba25d2', 37, 1, 'recorded_video', 1, 'D3', 'active', 180, 180, 180, NULL, 6, NULL, NULL, NULL, NULL, NULL, NULL, 'xyxy', 640, 360, 64, 48, 'ok', 'not_verified', 'complete', NULL, 0, 1, NULL, NULL, 6, 6, 0.51573255232402, NULL, 1, 'pending', NULL, NULL, NULL, NULL, '2026-12-13 03:36:08', '2026-12-13 03:36:10', NULL, 'medium', 'low', '[\"informational_scene_observation\"]', 'incident-grouping-v1'),
(929, 1, 34, '3e88618c-ddc8-4cba-bf39-be175fc10ae8', 41, 1, 'recorded_video', 1, 'D2', 'active', 225, 225, 225, NULL, 7.5, NULL, NULL, NULL, NULL, NULL, NULL, 'xyxy', 640, 360, 64, 48, 'ok', 'not_verified', 'complete', NULL, 0, 1, NULL, NULL, 7.5, 7.5, 0.41378292441368, NULL, 1, 'pending', NULL, NULL, NULL, NULL, '2026-12-13 03:36:08', '2026-12-13 03:36:10', NULL, 'medium', 'medium', '[\"medium_evidence_quality\"]', 'incident-grouping-v1'),
(930, 1, 34, '08918df5-6372-4799-9cac-713be1d41464', 41, 1, 'recorded_video', 1, 'D2', 'active', 255, 255, 255, NULL, 8.5, NULL, NULL, NULL, NULL, NULL, NULL, 'xyxy', 640, 360, 64, 48, 'ok', 'not_verified', 'complete', NULL, 0, 1, NULL, NULL, 8.5, 8.5, 0.42586427927017, NULL, 1, 'pending', NULL, NULL, NULL, NULL, '2026-12-13 03:36:08', '2026-12-13 03:36:10', NULL, 'medium', 'medium', '[\"medium_evidence_quality\"]', 'incident-grouping-v1'),
(931, 1, 34, 'f6abc074-3e35-409c-be3c-c8bcf6c29c58', 38, 1, 'recorded_video', 7, 'S3', 'active', 48, 63, 63, NULL, 2.1, 48, NULL, 1.6, NULL, 5, NULL, 'xyxy', 640, 360, 64, 48, 'ok', 'not_verified', 'complete', NULL, 0, 1, NULL, NULL, 1.6, 2.1, NULL, NULL, 0, 'pending', NULL, NULL, NULL, NULL, '2026-12-13 03:36:08', '2026-12-13 03:36:10', NULL, 'insufficient', 'low', '[\"diagnostic_tracking_state\"]', 'incident-grouping-v1'),
(932, 1, 34, '8e4b118f-2847-4531-a2c9-747260af8e4c', 39, 1, 'recorded_video', 5, 'S3', 'active', 54, 72, 72, NULL, 2.4, 54, NULL, 1.8, NULL, 6, NULL, 'xyxy', 640, 360, 64, 48, 'ok', 'not_verified', 'complete', NULL, 0, 1, NULL, NULL, 1.8, 2.4, NULL, NULL, 0, 'pending', NULL, NULL, NULL, NULL, '2026-12-13 03:36:08', '2026-12-13 03:36:10', NULL, 'insufficient', 'low', '[\"diagnostic_tracking_state\"]', 'incident-grouping-v1'),
(933, 1, 34, 'da447e98-0b62-4a41-8566-5c1e5b876797', 40, 1, 'recorded_video', 8, 'S3', 'active', 189, 204, 204, NULL, 6.8, 189, NULL, 6.3, NULL, 5, NULL, 'xyxy', 640, 360, 64, 48, 'ok', 'not_verified', 'complete', NULL, 0, 1, NULL, NULL, 6.3, 6.8, NULL, NULL, 1, 'pending', NULL, NULL, NULL, NULL, '2026-12-13 03:36:08', '2026-12-13 03:36:10', NULL, 'low', 'low', '[\"diagnostic_tracking_state\"]', 'incident-grouping-v1'),
(934, 1, 34, '9a33467b-7fc9-4cf9-896c-601d0027f1a0', 42, 1, 'recorded_video', 3, 'S3', 'active', 237, 252, 252, NULL, 8.4, 237, NULL, 7.9, NULL, 5, NULL, 'xyxy', 640, 360, 64, 48, 'ok', 'not_verified', 'complete', NULL, 0, 1, NULL, NULL, 7.9, 8.4, NULL, NULL, 1, 'pending', NULL, NULL, NULL, NULL, '2026-12-13 03:36:09', '2026-12-13 03:36:10', NULL, 'low', 'low', '[\"diagnostic_tracking_state\"]', 'incident-grouping-v1');

-- --------------------------------------------------------

--
-- Table structure for table `event_evidence`
--

CREATE TABLE `event_evidence` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `detection_event_id` bigint(20) UNSIGNED NOT NULL,
  `event_type` varchar(10) DEFAULT NULL,
  `file_path` varchar(500) NOT NULL,
  `file_type` enum('snapshot','clip') NOT NULL,
  `render_mode` varchar(20) NOT NULL DEFAULT 'trigger',
  `trigger_frame_number` int(11) DEFAULT NULL,
  `last_detection_frame_number` int(11) DEFAULT NULL,
  `last_detection_bbox_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`last_detection_bbox_json`)),
  `two_frame_evidence_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`two_frame_evidence_json`)),
  `presence_valid_detection_frame` int(11) DEFAULT NULL,
  `absence_source_frames_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`absence_source_frames_json`)),
  `frame_number` int(11) DEFAULT NULL,
  `captured_at_seconds` double DEFAULT NULL,
  `width` int(11) DEFAULT NULL,
  `height` int(11) DEFAULT NULL,
  `checksum_sha256` varchar(64) DEFAULT NULL,
  `integrity_status` varchar(20) NOT NULL DEFAULT 'not_verified',
  `completeness_status` varchar(20) NOT NULL DEFAULT 'complete',
  `missing_reason` varchar(30) DEFAULT NULL,
  `bbox_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`bbox_json`)),
  `debug_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`debug_json`)),
  `file_checksum` varchar(64) DEFAULT NULL,
  `archived_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `event_evidence`
--

INSERT INTO `event_evidence` (`id`, `detection_event_id`, `event_type`, `file_path`, `file_type`, `render_mode`, `trigger_frame_number`, `last_detection_frame_number`, `last_detection_bbox_json`, `two_frame_evidence_json`, `presence_valid_detection_frame`, `absence_source_frames_json`, `frame_number`, `captured_at_seconds`, `width`, `height`, `checksum_sha256`, `integrity_status`, `completeness_status`, `missing_reason`, `bbox_json`, `debug_json`, `file_checksum`, `archived_at`, `created_at`, `updated_at`, `deleted_at`) VALUES
(925, 912, 'S3', 'evidence/19/912_job_b104a65e-8fcb-4093-9697-09a6233e9546_frame_000057_track_t1_S3_1328cc58-9496-424f-af84-0a809b100a75.jpg', 'snapshot', 'trigger', 57, 42, '{\"x_min\":24.053253173828125,\"y_min\":196.4699249267578,\"x_max\":165.88479614257812,\"y_max\":233.29808044433594}', '{\"trigger_frame_number\":57,\"trigger_timestamp\":1.9,\"last_detection_frame_number\":42,\"last_detection_timestamp\":1.4,\"last_detection_bbox\":{\"x_min\":24.053253173828125,\"y_min\":196.4699249267578,\"x_max\":165.88479614257812,\"y_max\":233.29808044433594},\"absence_processed_frames\":5,\"absence_seconds\":0.5,\"absence_source_frames\":[43,44,45,46,47,48,49,50,51,52,53,54,55,56],\"bbox_format\":\"xyxy\",\"processed_frame_size\":{\"width\":640,\"height\":360},\"source_frame_size\":{\"width\":64,\"height\":48}}', NULL, '[43,44,45,46,47,48,49,50,51,52,53,54,55,56]', 57, 1.9, 640, 360, '04659632f0630d7a2eb2bcd63bcaf324a5279896716173200c05d1af828ce35f', 'verified', 'complete', NULL, '\"{\\\"x_min\\\":24.053253173828125,\\\"y_min\\\":196.4699249267578,\\\"x_max\\\":165.88479614257812,\\\"y_max\\\":233.29808044433594}\"', '\"{\\\"remote_event_id\\\":\\\"9b0cc432-83d8-4bf0-8a5e-c5f4f8f42d26\\\",\\\"evidence_id\\\":\\\"1328cc58-9496-424f-af84-0a809b100a75\\\",\\\"event_code\\\":\\\"S3\\\",\\\"track_id\\\":1,\\\"event_frame_number\\\":42,\\\"source_bbox\\\":{\\\"x_min\\\":24.053253173828125,\\\"y_min\\\":196.4699249267578,\\\"x_max\\\":165.88479614257812,\\\"y_max\\\":233.29808044433594},\\\"bbox_format\\\":\\\"xyxy\\\",\\\"rendered_bbox\\\":{\\\"x_min\\\":24.053253173828125,\\\"y_min\\\":196.4699249267578,\\\"x_max\\\":165.88479614257812,\\\"y_max\\\":233.29808044433594},\\\"original_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"rendered_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"last_valid_detection_frame\\\":42,\\\"absence_frames\\\":5,\\\"SHA256\\\":\\\"04659632f0630d7a2eb2bcd63bcaf324a5279896716173200c05d1af828ce35f\\\"}\"', NULL, NULL, '2026-12-09 21:38:23', '2026-12-12 23:31:38', '2026-12-12 23:31:38'),
(926, 912, 'S3', 'evidence/19/912_job_b104a65e-8fcb-4093-9697-09a6233e9546_frame_000042_track_t1_S3_12c019df-8205-439f-b165-4981b9ac4bcc.jpg', 'snapshot', 'last_detected', 57, 42, '{\"x_min\":24.053253173828125,\"y_min\":196.4699249267578,\"x_max\":165.88479614257812,\"y_max\":233.29808044433594}', '{\"trigger_frame_number\":57,\"trigger_timestamp\":1.9,\"last_detection_frame_number\":42,\"last_detection_timestamp\":1.4,\"last_detection_bbox\":{\"x_min\":24.053253173828125,\"y_min\":196.4699249267578,\"x_max\":165.88479614257812,\"y_max\":233.29808044433594},\"absence_processed_frames\":5,\"absence_seconds\":0.5,\"absence_source_frames\":[43,44,45,46,47,48,49,50,51,52,53,54,55,56],\"bbox_format\":\"xyxy\",\"processed_frame_size\":{\"width\":640,\"height\":360},\"source_frame_size\":{\"width\":64,\"height\":48}}', NULL, '[43,44,45,46,47,48,49,50,51,52,53,54,55,56]', 42, 1.4, 640, 360, '9dde0d0e52710a7c23d7c4824ea06bf62afe5b65d745a034a127320e3a1551f9', 'verified', 'complete', NULL, '\"{\\\"x_min\\\":24.053253173828125,\\\"y_min\\\":196.4699249267578,\\\"x_max\\\":165.88479614257812,\\\"y_max\\\":233.29808044433594}\"', '\"{\\\"remote_event_id\\\":\\\"9b0cc432-83d8-4bf0-8a5e-c5f4f8f42d26\\\",\\\"evidence_id\\\":\\\"12c019df-8205-439f-b165-4981b9ac4bcc\\\",\\\"event_code\\\":\\\"S3\\\",\\\"track_id\\\":1,\\\"event_frame_number\\\":42,\\\"source_bbox\\\":{\\\"x_min\\\":24.053253173828125,\\\"y_min\\\":196.4699249267578,\\\"x_max\\\":165.88479614257812,\\\"y_max\\\":233.29808044433594},\\\"bbox_format\\\":\\\"xyxy\\\",\\\"rendered_bbox\\\":{\\\"x_min\\\":24.053253173828125,\\\"y_min\\\":196.4699249267578,\\\"x_max\\\":165.88479614257812,\\\"y_max\\\":233.29808044433594},\\\"original_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"rendered_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"last_valid_detection_frame\\\":42,\\\"absence_frames\\\":5,\\\"SHA256\\\":\\\"9dde0d0e52710a7c23d7c4824ea06bf62afe5b65d745a034a127320e3a1551f9\\\"}\"', NULL, NULL, '2026-12-09 21:38:23', '2026-12-12 23:31:38', '2026-12-12 23:31:38'),
(927, 913, 'S3', 'evidence/19/913_job_b104a65e-8fcb-4093-9697-09a6233e9546_frame_000093_track_t2_S3_56f46a37-ad8e-472f-8b62-d2e6db70ffac.jpg', 'snapshot', 'trigger', 93, 78, '{\"x_min\":175.803466796875,\"y_min\":184.5701904296875,\"x_max\":271.033935546875,\"y_max\":233.63442993164062}', '{\"trigger_frame_number\":93,\"trigger_timestamp\":3.1,\"last_detection_frame_number\":78,\"last_detection_timestamp\":2.6,\"last_detection_bbox\":{\"x_min\":175.803466796875,\"y_min\":184.5701904296875,\"x_max\":271.033935546875,\"y_max\":233.63442993164062},\"absence_processed_frames\":5,\"absence_seconds\":0.5,\"absence_source_frames\":[79,80,81,82,83,84,85,86,87,88,89,90,91,92],\"bbox_format\":\"xyxy\",\"processed_frame_size\":{\"width\":640,\"height\":360},\"source_frame_size\":{\"width\":64,\"height\":48}}', NULL, '[79,80,81,82,83,84,85,86,87,88,89,90,91,92]', 93, 3.1, 640, 360, '8c867e924d7170e118a356e2c799b33c75bc2d9b724bdd1bf56cd7ae97f8a990', 'verified', 'complete', NULL, '\"{\\\"x_min\\\":175.803466796875,\\\"y_min\\\":184.5701904296875,\\\"x_max\\\":271.033935546875,\\\"y_max\\\":233.63442993164062}\"', '\"{\\\"remote_event_id\\\":\\\"7f2df2ee-fe75-4a97-af6e-677738c81d60\\\",\\\"evidence_id\\\":\\\"56f46a37-ad8e-472f-8b62-d2e6db70ffac\\\",\\\"event_code\\\":\\\"S3\\\",\\\"track_id\\\":2,\\\"event_frame_number\\\":78,\\\"source_bbox\\\":{\\\"x_min\\\":175.803466796875,\\\"y_min\\\":184.5701904296875,\\\"x_max\\\":271.033935546875,\\\"y_max\\\":233.63442993164062},\\\"bbox_format\\\":\\\"xyxy\\\",\\\"rendered_bbox\\\":{\\\"x_min\\\":175.803466796875,\\\"y_min\\\":184.5701904296875,\\\"x_max\\\":271.033935546875,\\\"y_max\\\":233.63442993164062},\\\"original_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"rendered_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"last_valid_detection_frame\\\":78,\\\"absence_frames\\\":5,\\\"SHA256\\\":\\\"8c867e924d7170e118a356e2c799b33c75bc2d9b724bdd1bf56cd7ae97f8a990\\\"}\"', NULL, NULL, '2026-12-09 21:38:23', '2026-12-12 23:31:38', '2026-12-12 23:31:38'),
(928, 913, 'S3', 'evidence/19/913_job_b104a65e-8fcb-4093-9697-09a6233e9546_frame_000078_track_t2_S3_635878eb-7073-4aad-9721-be3b0d8b1786.jpg', 'snapshot', 'last_detected', 93, 78, '{\"x_min\":175.803466796875,\"y_min\":184.5701904296875,\"x_max\":271.033935546875,\"y_max\":233.63442993164062}', '{\"trigger_frame_number\":93,\"trigger_timestamp\":3.1,\"last_detection_frame_number\":78,\"last_detection_timestamp\":2.6,\"last_detection_bbox\":{\"x_min\":175.803466796875,\"y_min\":184.5701904296875,\"x_max\":271.033935546875,\"y_max\":233.63442993164062},\"absence_processed_frames\":5,\"absence_seconds\":0.5,\"absence_source_frames\":[79,80,81,82,83,84,85,86,87,88,89,90,91,92],\"bbox_format\":\"xyxy\",\"processed_frame_size\":{\"width\":640,\"height\":360},\"source_frame_size\":{\"width\":64,\"height\":48}}', NULL, '[79,80,81,82,83,84,85,86,87,88,89,90,91,92]', 78, 2.6, 640, 360, '51b18ff5dbcfed6e4198be1aee962e40053206eaf3ee899ca43a7cc99786f57a', 'verified', 'complete', NULL, '\"{\\\"x_min\\\":175.803466796875,\\\"y_min\\\":184.5701904296875,\\\"x_max\\\":271.033935546875,\\\"y_max\\\":233.63442993164062}\"', '\"{\\\"remote_event_id\\\":\\\"7f2df2ee-fe75-4a97-af6e-677738c81d60\\\",\\\"evidence_id\\\":\\\"635878eb-7073-4aad-9721-be3b0d8b1786\\\",\\\"event_code\\\":\\\"S3\\\",\\\"track_id\\\":2,\\\"event_frame_number\\\":78,\\\"source_bbox\\\":{\\\"x_min\\\":175.803466796875,\\\"y_min\\\":184.5701904296875,\\\"x_max\\\":271.033935546875,\\\"y_max\\\":233.63442993164062},\\\"bbox_format\\\":\\\"xyxy\\\",\\\"rendered_bbox\\\":{\\\"x_min\\\":175.803466796875,\\\"y_min\\\":184.5701904296875,\\\"x_max\\\":271.033935546875,\\\"y_max\\\":233.63442993164062},\\\"original_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"rendered_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"last_valid_detection_frame\\\":78,\\\"absence_frames\\\":5,\\\"SHA256\\\":\\\"51b18ff5dbcfed6e4198be1aee962e40053206eaf3ee899ca43a7cc99786f57a\\\"}\"', NULL, NULL, '2026-12-09 21:38:23', '2026-12-12 23:31:38', '2026-12-12 23:31:38'),
(929, 914, 'D3', 'evidence/22/914_job_9ac762b6-8531-45cd-9184-42d8d29a426b_frame_000000_track_t1_D3_2ca80009-c1ac-4a38-9847-c22da192efa4.jpg', 'snapshot', 'trigger', 0, NULL, '{\"x_min\":346.61126708984375,\"y_min\":80.56146240234375,\"x_max\":627.4327392578125,\"y_max\":316.3025207519531}', NULL, NULL, NULL, 0, 0, 640, 360, 'c34141e0c1270acb114210fd59254fdaa53221f3a6dd2670fd4ed5139d2a7b9f', 'verified', 'complete', NULL, '\"{\\\"x_min\\\":346.61126708984375,\\\"y_min\\\":80.56146240234375,\\\"x_max\\\":627.4327392578125,\\\"y_max\\\":316.3025207519531}\"', '\"{\\\"remote_event_id\\\":\\\"f278c978-4650-4149-8aac-5562cb45728f\\\",\\\"evidence_id\\\":\\\"2ca80009-c1ac-4a38-9847-c22da192efa4\\\",\\\"event_code\\\":\\\"D3\\\",\\\"track_id\\\":1,\\\"event_frame_number\\\":0,\\\"source_bbox\\\":{\\\"x_min\\\":346.61126708984375,\\\"y_min\\\":80.56146240234375,\\\"x_max\\\":627.4327392578125,\\\"y_max\\\":316.3025207519531},\\\"bbox_format\\\":\\\"xyxy\\\",\\\"rendered_bbox\\\":{\\\"x_min\\\":346.61126708984375,\\\"y_min\\\":80.56146240234375,\\\"x_max\\\":627.4327392578125,\\\"y_max\\\":316.3025207519531},\\\"original_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"rendered_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"last_valid_detection_frame\\\":null,\\\"absence_frames\\\":null,\\\"SHA256\\\":\\\"c34141e0c1270acb114210fd59254fdaa53221f3a6dd2670fd4ed5139d2a7b9f\\\"}\"', NULL, NULL, '2026-12-12 21:36:29', '2026-12-12 23:31:38', '2026-12-12 23:31:38'),
(930, 915, 'D3', 'evidence/22/915_job_9ac762b6-8531-45cd-9184-42d8d29a426b_frame_000123_track_t1_D3_fc48a7e3-147b-4d29-8713-168b64b18ada.jpg', 'snapshot', 'trigger', 123, NULL, '{\"x_min\":355.74200439453125,\"y_min\":85.28903198242188,\"x_max\":630.7747192382812,\"y_max\":318.1065979003906}', NULL, NULL, NULL, 123, 4.1, 640, 360, '1fe63f21414014d9bed04ac6e1fea059395758c4250e61e9d440f94e52842bac', 'verified', 'complete', NULL, '\"{\\\"x_min\\\":355.74200439453125,\\\"y_min\\\":85.28903198242188,\\\"x_max\\\":630.7747192382812,\\\"y_max\\\":318.1065979003906}\"', '\"{\\\"remote_event_id\\\":\\\"645caa4a-bfda-411f-b9ff-27e4575a3672\\\",\\\"evidence_id\\\":\\\"fc48a7e3-147b-4d29-8713-168b64b18ada\\\",\\\"event_code\\\":\\\"D3\\\",\\\"track_id\\\":1,\\\"event_frame_number\\\":123,\\\"source_bbox\\\":{\\\"x_min\\\":355.74200439453125,\\\"y_min\\\":85.28903198242188,\\\"x_max\\\":630.7747192382812,\\\"y_max\\\":318.1065979003906},\\\"bbox_format\\\":\\\"xyxy\\\",\\\"rendered_bbox\\\":{\\\"x_min\\\":355.74200439453125,\\\"y_min\\\":85.28903198242188,\\\"x_max\\\":630.7747192382812,\\\"y_max\\\":318.1065979003906},\\\"original_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"rendered_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"last_valid_detection_frame\\\":null,\\\"absence_frames\\\":null,\\\"SHA256\\\":\\\"1fe63f21414014d9bed04ac6e1fea059395758c4250e61e9d440f94e52842bac\\\"}\"', NULL, NULL, '2026-12-12 21:36:29', '2026-12-12 23:31:38', '2026-12-12 23:31:38'),
(931, 916, 'D3', 'evidence/22/916_job_9ac762b6-8531-45cd-9184-42d8d29a426b_frame_000213_track_t1_D3_d358ce28-e51f-4011-9122-ed3611577561.jpg', 'snapshot', 'trigger', 213, NULL, '{\"x_min\":354.20904541015625,\"y_min\":89.56177520751953,\"x_max\":628.6482543945312,\"y_max\":317.55255126953125}', NULL, NULL, NULL, 213, 7.1, 640, 360, 'ba356fce6681d328a0f54f616f879a16cc0321906259cab8fc7c18e65fb613d3', 'verified', 'complete', NULL, '\"{\\\"x_min\\\":354.20904541015625,\\\"y_min\\\":89.56177520751953,\\\"x_max\\\":628.6482543945312,\\\"y_max\\\":317.55255126953125}\"', '\"{\\\"remote_event_id\\\":\\\"f5076c75-4a10-4711-87d1-45a94f6cf3a3\\\",\\\"evidence_id\\\":\\\"d358ce28-e51f-4011-9122-ed3611577561\\\",\\\"event_code\\\":\\\"D3\\\",\\\"track_id\\\":1,\\\"event_frame_number\\\":213,\\\"source_bbox\\\":{\\\"x_min\\\":354.20904541015625,\\\"y_min\\\":89.56177520751953,\\\"x_max\\\":628.6482543945312,\\\"y_max\\\":317.55255126953125},\\\"bbox_format\\\":\\\"xyxy\\\",\\\"rendered_bbox\\\":{\\\"x_min\\\":354.20904541015625,\\\"y_min\\\":89.56177520751953,\\\"x_max\\\":628.6482543945312,\\\"y_max\\\":317.55255126953125},\\\"original_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"rendered_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"last_valid_detection_frame\\\":null,\\\"absence_frames\\\":null,\\\"SHA256\\\":\\\"ba356fce6681d328a0f54f616f879a16cc0321906259cab8fc7c18e65fb613d3\\\"}\"', NULL, NULL, '2026-12-12 21:36:29', '2026-12-12 23:31:38', '2026-12-12 23:31:38'),
(932, 917, 'D3', 'evidence/22/917_job_9ac762b6-8531-45cd-9184-42d8d29a426b_frame_000384_track_t1_D3_6b42391f-31f3-4e45-bdbe-04d663f4de15.jpg', 'snapshot', 'trigger', 384, NULL, '{\"x_min\":344.28985595703125,\"y_min\":89.58010864257812,\"x_max\":627.1732177734375,\"y_max\":317.264892578125}', NULL, NULL, NULL, 384, 12.8, 640, 360, '6fffa5d3ba8c2618b89c402022a5b8a38872e091932101b9b215c8039c00f27b', 'verified', 'complete', NULL, '\"{\\\"x_min\\\":344.28985595703125,\\\"y_min\\\":89.58010864257812,\\\"x_max\\\":627.1732177734375,\\\"y_max\\\":317.264892578125}\"', '\"{\\\"remote_event_id\\\":\\\"c9533faa-3e09-4c4b-b1b2-afa75c5eb6dd\\\",\\\"evidence_id\\\":\\\"6b42391f-31f3-4e45-bdbe-04d663f4de15\\\",\\\"event_code\\\":\\\"D3\\\",\\\"track_id\\\":1,\\\"event_frame_number\\\":384,\\\"source_bbox\\\":{\\\"x_min\\\":344.28985595703125,\\\"y_min\\\":89.58010864257812,\\\"x_max\\\":627.1732177734375,\\\"y_max\\\":317.264892578125},\\\"bbox_format\\\":\\\"xyxy\\\",\\\"rendered_bbox\\\":{\\\"x_min\\\":344.28985595703125,\\\"y_min\\\":89.58010864257812,\\\"x_max\\\":627.1732177734375,\\\"y_max\\\":317.264892578125},\\\"original_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"rendered_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"last_valid_detection_frame\\\":null,\\\"absence_frames\\\":null,\\\"SHA256\\\":\\\"6fffa5d3ba8c2618b89c402022a5b8a38872e091932101b9b215c8039c00f27b\\\"}\"', NULL, NULL, '2026-12-12 21:36:30', '2026-12-12 23:31:35', '2026-12-12 23:31:35'),
(933, 918, 'D3', 'evidence/22/918_job_9ac762b6-8531-45cd-9184-42d8d29a426b_frame_000474_track_t1_D3_07480fda-c045-41d6-821e-0f7903027599.jpg', 'snapshot', 'trigger', 474, NULL, '{\"x_min\":334.819580078125,\"y_min\":91.30628204345703,\"x_max\":627.3092651367188,\"y_max\":316.8568115234375}', NULL, NULL, NULL, 474, 15.8, 640, 360, '100aab8c484ad873bdfa176d99d45492d44b2b406fa73b6b8f9e6c739040a464', 'verified', 'complete', NULL, '\"{\\\"x_min\\\":334.819580078125,\\\"y_min\\\":91.30628204345703,\\\"x_max\\\":627.3092651367188,\\\"y_max\\\":316.8568115234375}\"', '\"{\\\"remote_event_id\\\":\\\"2af1eb43-f687-4604-8f4f-d2d507e3b4bf\\\",\\\"evidence_id\\\":\\\"07480fda-c045-41d6-821e-0f7903027599\\\",\\\"event_code\\\":\\\"D3\\\",\\\"track_id\\\":1,\\\"event_frame_number\\\":474,\\\"source_bbox\\\":{\\\"x_min\\\":334.819580078125,\\\"y_min\\\":91.30628204345703,\\\"x_max\\\":627.3092651367188,\\\"y_max\\\":316.8568115234375},\\\"bbox_format\\\":\\\"xyxy\\\",\\\"rendered_bbox\\\":{\\\"x_min\\\":334.819580078125,\\\"y_min\\\":91.30628204345703,\\\"x_max\\\":627.3092651367188,\\\"y_max\\\":316.8568115234375},\\\"original_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"rendered_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"last_valid_detection_frame\\\":null,\\\"absence_frames\\\":null,\\\"SHA256\\\":\\\"100aab8c484ad873bdfa176d99d45492d44b2b406fa73b6b8f9e6c739040a464\\\"}\"', NULL, NULL, '2026-12-12 21:36:30', '2026-12-12 23:31:35', '2026-12-12 23:31:35'),
(934, 919, 'D3', 'evidence/22/919_job_9ac762b6-8531-45cd-9184-42d8d29a426b_frame_000651_track_t1_D3_813b7a7a-5913-46fe-bb58-52908cf9b6c6.jpg', 'snapshot', 'trigger', 651, NULL, '{\"x_min\":346.6373291015625,\"y_min\":88.13111114501953,\"x_max\":627.0587158203125,\"y_max\":316.7108154296875}', NULL, NULL, NULL, 651, 21.7, 640, 360, 'c75ea53bd409d4a154b654a7f1f2aef8090800d1ed5b0347e32fff68ae76de18', 'verified', 'complete', NULL, '\"{\\\"x_min\\\":346.6373291015625,\\\"y_min\\\":88.13111114501953,\\\"x_max\\\":627.0587158203125,\\\"y_max\\\":316.7108154296875}\"', '\"{\\\"remote_event_id\\\":\\\"9a05b584-ce7d-49c6-935d-145c34b9b719\\\",\\\"evidence_id\\\":\\\"813b7a7a-5913-46fe-bb58-52908cf9b6c6\\\",\\\"event_code\\\":\\\"D3\\\",\\\"track_id\\\":1,\\\"event_frame_number\\\":651,\\\"source_bbox\\\":{\\\"x_min\\\":346.6373291015625,\\\"y_min\\\":88.13111114501953,\\\"x_max\\\":627.0587158203125,\\\"y_max\\\":316.7108154296875},\\\"bbox_format\\\":\\\"xyxy\\\",\\\"rendered_bbox\\\":{\\\"x_min\\\":346.6373291015625,\\\"y_min\\\":88.13111114501953,\\\"x_max\\\":627.0587158203125,\\\"y_max\\\":316.7108154296875},\\\"original_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"rendered_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"last_valid_detection_frame\\\":null,\\\"absence_frames\\\":null,\\\"SHA256\\\":\\\"c75ea53bd409d4a154b654a7f1f2aef8090800d1ed5b0347e32fff68ae76de18\\\"}\"', NULL, NULL, '2026-12-12 21:36:30', '2026-12-12 23:31:35', '2026-12-12 23:31:35'),
(935, 920, 'S3', 'evidence/22/920_job_9ac762b6-8531-45cd-9184-42d8d29a426b_frame_000138_track_t6_S3_523b144a-5744-453f-b356-9d59832f6738.jpg', 'snapshot', 'trigger', 138, 123, '{\"x_min\":338.7550048828125,\"y_min\":55.891326904296875,\"x_max\":383.98681640625,\"y_max\":126.4710693359375}', '{\"trigger_frame_number\":138,\"trigger_timestamp\":4.6,\"last_detection_frame_number\":123,\"last_detection_timestamp\":4.1,\"last_detection_bbox\":{\"x_min\":338.7550048828125,\"y_min\":55.891326904296875,\"x_max\":383.98681640625,\"y_max\":126.4710693359375},\"absence_processed_frames\":5,\"absence_seconds\":0.5,\"absence_source_frames\":[124,125,126,127,128,129,130,131,132,133,134,135,136,137],\"bbox_format\":\"xyxy\",\"processed_frame_size\":{\"width\":640,\"height\":360},\"source_frame_size\":{\"width\":64,\"height\":48}}', NULL, '[124,125,126,127,128,129,130,131,132,133,134,135,136,137]', 138, 4.6, 640, 360, '6b9bc54a9d0f38cf6a94ec83b47d12b21a4f28845e06bd0055338588fdb502f7', 'verified', 'complete', NULL, '\"{\\\"x_min\\\":338.7550048828125,\\\"y_min\\\":55.891326904296875,\\\"x_max\\\":383.98681640625,\\\"y_max\\\":126.4710693359375}\"', '\"{\\\"remote_event_id\\\":\\\"90bea785-ba2c-43a8-9eb8-5c27c6109a4a\\\",\\\"evidence_id\\\":\\\"523b144a-5744-453f-b356-9d59832f6738\\\",\\\"event_code\\\":\\\"S3\\\",\\\"track_id\\\":6,\\\"event_frame_number\\\":123,\\\"source_bbox\\\":{\\\"x_min\\\":338.7550048828125,\\\"y_min\\\":55.891326904296875,\\\"x_max\\\":383.98681640625,\\\"y_max\\\":126.4710693359375},\\\"bbox_format\\\":\\\"xyxy\\\",\\\"rendered_bbox\\\":{\\\"x_min\\\":338.7550048828125,\\\"y_min\\\":55.891326904296875,\\\"x_max\\\":383.98681640625,\\\"y_max\\\":126.4710693359375},\\\"original_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"rendered_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"last_valid_detection_frame\\\":123,\\\"absence_frames\\\":5,\\\"SHA256\\\":\\\"6b9bc54a9d0f38cf6a94ec83b47d12b21a4f28845e06bd0055338588fdb502f7\\\"}\"', NULL, NULL, '2026-12-12 21:36:30', '2026-12-12 23:31:38', '2026-12-12 23:31:38'),
(936, 920, 'S3', 'evidence/22/920_job_9ac762b6-8531-45cd-9184-42d8d29a426b_frame_000123_track_t6_S3_6bcd6162-fa80-4c33-8b7d-cd0ea296f460.jpg', 'snapshot', 'last_detected', 138, 123, '{\"x_min\":338.7550048828125,\"y_min\":55.891326904296875,\"x_max\":383.98681640625,\"y_max\":126.4710693359375}', '{\"trigger_frame_number\":138,\"trigger_timestamp\":4.6,\"last_detection_frame_number\":123,\"last_detection_timestamp\":4.1,\"last_detection_bbox\":{\"x_min\":338.7550048828125,\"y_min\":55.891326904296875,\"x_max\":383.98681640625,\"y_max\":126.4710693359375},\"absence_processed_frames\":5,\"absence_seconds\":0.5,\"absence_source_frames\":[124,125,126,127,128,129,130,131,132,133,134,135,136,137],\"bbox_format\":\"xyxy\",\"processed_frame_size\":{\"width\":640,\"height\":360},\"source_frame_size\":{\"width\":64,\"height\":48}}', NULL, '[124,125,126,127,128,129,130,131,132,133,134,135,136,137]', 123, 4.1, 640, 360, 'cfbda7c4629e95f6c587538830e58dfb0960df1a4e309758476e5eae15214acc', 'verified', 'complete', NULL, '\"{\\\"x_min\\\":338.7550048828125,\\\"y_min\\\":55.891326904296875,\\\"x_max\\\":383.98681640625,\\\"y_max\\\":126.4710693359375}\"', '\"{\\\"remote_event_id\\\":\\\"90bea785-ba2c-43a8-9eb8-5c27c6109a4a\\\",\\\"evidence_id\\\":\\\"6bcd6162-fa80-4c33-8b7d-cd0ea296f460\\\",\\\"event_code\\\":\\\"S3\\\",\\\"track_id\\\":6,\\\"event_frame_number\\\":123,\\\"source_bbox\\\":{\\\"x_min\\\":338.7550048828125,\\\"y_min\\\":55.891326904296875,\\\"x_max\\\":383.98681640625,\\\"y_max\\\":126.4710693359375},\\\"bbox_format\\\":\\\"xyxy\\\",\\\"rendered_bbox\\\":{\\\"x_min\\\":338.7550048828125,\\\"y_min\\\":55.891326904296875,\\\"x_max\\\":383.98681640625,\\\"y_max\\\":126.4710693359375},\\\"original_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"rendered_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"last_valid_detection_frame\\\":123,\\\"absence_frames\\\":5,\\\"SHA256\\\":\\\"cfbda7c4629e95f6c587538830e58dfb0960df1a4e309758476e5eae15214acc\\\"}\"', NULL, NULL, '2026-12-12 21:36:30', '2026-12-12 23:31:38', '2026-12-12 23:31:38'),
(937, 921, 'S3', 'evidence/22/921_job_9ac762b6-8531-45cd-9184-42d8d29a426b_frame_000141_track_t5_S3_5623bff9-f57f-4892-9c77-28106000cc22.jpg', 'snapshot', 'trigger', 141, 126, '{\"x_min\":347.6883544921875,\"y_min\":57.59278869628906,\"x_max\":414.9659423828125,\"y_max\":145.29478454589844}', '{\"trigger_frame_number\":141,\"trigger_timestamp\":4.7,\"last_detection_frame_number\":126,\"last_detection_timestamp\":4.2,\"last_detection_bbox\":{\"x_min\":347.6883544921875,\"y_min\":57.59278869628906,\"x_max\":414.9659423828125,\"y_max\":145.29478454589844},\"absence_processed_frames\":5,\"absence_seconds\":0.5,\"absence_source_frames\":[127,128,129,130,131,132,133,134,135,136,137,138,139,140],\"bbox_format\":\"xyxy\",\"processed_frame_size\":{\"width\":640,\"height\":360},\"source_frame_size\":{\"width\":64,\"height\":48}}', NULL, '[127,128,129,130,131,132,133,134,135,136,137,138,139,140]', 141, 4.7, 640, 360, 'c23b3417af65ed335cb0e5d31a0620f5a7df2e66001827f3559d73116816e049', 'verified', 'complete', NULL, '\"{\\\"x_min\\\":347.6883544921875,\\\"y_min\\\":57.59278869628906,\\\"x_max\\\":414.9659423828125,\\\"y_max\\\":145.29478454589844}\"', '\"{\\\"remote_event_id\\\":\\\"e3fa4a8a-8c5d-4335-8b0b-7b0fc0be6174\\\",\\\"evidence_id\\\":\\\"5623bff9-f57f-4892-9c77-28106000cc22\\\",\\\"event_code\\\":\\\"S3\\\",\\\"track_id\\\":5,\\\"event_frame_number\\\":126,\\\"source_bbox\\\":{\\\"x_min\\\":347.6883544921875,\\\"y_min\\\":57.59278869628906,\\\"x_max\\\":414.9659423828125,\\\"y_max\\\":145.29478454589844},\\\"bbox_format\\\":\\\"xyxy\\\",\\\"rendered_bbox\\\":{\\\"x_min\\\":347.6883544921875,\\\"y_min\\\":57.59278869628906,\\\"x_max\\\":414.9659423828125,\\\"y_max\\\":145.29478454589844},\\\"original_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"rendered_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"last_valid_detection_frame\\\":126,\\\"absence_frames\\\":5,\\\"SHA256\\\":\\\"c23b3417af65ed335cb0e5d31a0620f5a7df2e66001827f3559d73116816e049\\\"}\"', NULL, NULL, '2026-12-12 21:36:30', '2026-12-12 23:31:38', '2026-12-12 23:31:38'),
(938, 921, 'S3', 'evidence/22/921_job_9ac762b6-8531-45cd-9184-42d8d29a426b_frame_000126_track_t5_S3_3f70a0a2-c348-4510-b4c2-f04fab098ca6.jpg', 'snapshot', 'last_detected', 141, 126, '{\"x_min\":347.6883544921875,\"y_min\":57.59278869628906,\"x_max\":414.9659423828125,\"y_max\":145.29478454589844}', '{\"trigger_frame_number\":141,\"trigger_timestamp\":4.7,\"last_detection_frame_number\":126,\"last_detection_timestamp\":4.2,\"last_detection_bbox\":{\"x_min\":347.6883544921875,\"y_min\":57.59278869628906,\"x_max\":414.9659423828125,\"y_max\":145.29478454589844},\"absence_processed_frames\":5,\"absence_seconds\":0.5,\"absence_source_frames\":[127,128,129,130,131,132,133,134,135,136,137,138,139,140],\"bbox_format\":\"xyxy\",\"processed_frame_size\":{\"width\":640,\"height\":360},\"source_frame_size\":{\"width\":64,\"height\":48}}', NULL, '[127,128,129,130,131,132,133,134,135,136,137,138,139,140]', 126, 4.2, 640, 360, 'ba8bee5fceb843d11bed9d004cd05dd1142e53f53ebf57dcc335ed3d97079e0d', 'verified', 'complete', NULL, '\"{\\\"x_min\\\":347.6883544921875,\\\"y_min\\\":57.59278869628906,\\\"x_max\\\":414.9659423828125,\\\"y_max\\\":145.29478454589844}\"', '\"{\\\"remote_event_id\\\":\\\"e3fa4a8a-8c5d-4335-8b0b-7b0fc0be6174\\\",\\\"evidence_id\\\":\\\"3f70a0a2-c348-4510-b4c2-f04fab098ca6\\\",\\\"event_code\\\":\\\"S3\\\",\\\"track_id\\\":5,\\\"event_frame_number\\\":126,\\\"source_bbox\\\":{\\\"x_min\\\":347.6883544921875,\\\"y_min\\\":57.59278869628906,\\\"x_max\\\":414.9659423828125,\\\"y_max\\\":145.29478454589844},\\\"bbox_format\\\":\\\"xyxy\\\",\\\"rendered_bbox\\\":{\\\"x_min\\\":347.6883544921875,\\\"y_min\\\":57.59278869628906,\\\"x_max\\\":414.9659423828125,\\\"y_max\\\":145.29478454589844},\\\"original_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"rendered_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"last_valid_detection_frame\\\":126,\\\"absence_frames\\\":5,\\\"SHA256\\\":\\\"ba8bee5fceb843d11bed9d004cd05dd1142e53f53ebf57dcc335ed3d97079e0d\\\"}\"', NULL, NULL, '2026-12-12 21:36:31', '2026-12-12 23:31:35', '2026-12-12 23:31:35'),
(939, 922, 'S3', 'evidence/22/922_job_9ac762b6-8531-45cd-9184-42d8d29a426b_frame_000213_track_t8_S3_59825c2e-f069-4ccf-88ab-18f80abf7789.jpg', 'snapshot', 'trigger', 213, 198, '{\"x_min\":337.17913818359375,\"y_min\":57.08795166015625,\"x_max\":386.9716796875,\"y_max\":132.62188720703125}', '{\"trigger_frame_number\":213,\"trigger_timestamp\":7.1,\"last_detection_frame_number\":198,\"last_detection_timestamp\":6.6,\"last_detection_bbox\":{\"x_min\":337.17913818359375,\"y_min\":57.08795166015625,\"x_max\":386.9716796875,\"y_max\":132.62188720703125},\"absence_processed_frames\":5,\"absence_seconds\":0.5,\"absence_source_frames\":[199,200,201,202,203,204,205,206,207,208,209,210,211,212],\"bbox_format\":\"xyxy\",\"processed_frame_size\":{\"width\":640,\"height\":360},\"source_frame_size\":{\"width\":64,\"height\":48}}', NULL, '[199,200,201,202,203,204,205,206,207,208,209,210,211,212]', 213, 7.1, 640, 360, '8aa8ac1e3b72f174ce62d5dbd44ea24d3e16f4791deb8b47b27754445d4dcc85', 'verified', 'complete', NULL, '\"{\\\"x_min\\\":337.17913818359375,\\\"y_min\\\":57.08795166015625,\\\"x_max\\\":386.9716796875,\\\"y_max\\\":132.62188720703125}\"', '\"{\\\"remote_event_id\\\":\\\"09e04cc3-f788-4da5-a173-97d49b0accfd\\\",\\\"evidence_id\\\":\\\"59825c2e-f069-4ccf-88ab-18f80abf7789\\\",\\\"event_code\\\":\\\"S3\\\",\\\"track_id\\\":8,\\\"event_frame_number\\\":198,\\\"source_bbox\\\":{\\\"x_min\\\":337.17913818359375,\\\"y_min\\\":57.08795166015625,\\\"x_max\\\":386.9716796875,\\\"y_max\\\":132.62188720703125},\\\"bbox_format\\\":\\\"xyxy\\\",\\\"rendered_bbox\\\":{\\\"x_min\\\":337.17913818359375,\\\"y_min\\\":57.08795166015625,\\\"x_max\\\":386.9716796875,\\\"y_max\\\":132.62188720703125},\\\"original_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"rendered_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"last_valid_detection_frame\\\":198,\\\"absence_frames\\\":5,\\\"SHA256\\\":\\\"8aa8ac1e3b72f174ce62d5dbd44ea24d3e16f4791deb8b47b27754445d4dcc85\\\"}\"', NULL, NULL, '2026-12-12 21:36:31', '2026-12-12 23:31:35', '2026-12-12 23:31:35'),
(940, 922, 'S3', 'evidence/22/922_job_9ac762b6-8531-45cd-9184-42d8d29a426b_frame_000198_track_t8_S3_72c09d74-0c66-4e53-9ec2-38cc6df80c1d.jpg', 'snapshot', 'last_detected', 213, 198, '{\"x_min\":337.17913818359375,\"y_min\":57.08795166015625,\"x_max\":386.9716796875,\"y_max\":132.62188720703125}', '{\"trigger_frame_number\":213,\"trigger_timestamp\":7.1,\"last_detection_frame_number\":198,\"last_detection_timestamp\":6.6,\"last_detection_bbox\":{\"x_min\":337.17913818359375,\"y_min\":57.08795166015625,\"x_max\":386.9716796875,\"y_max\":132.62188720703125},\"absence_processed_frames\":5,\"absence_seconds\":0.5,\"absence_source_frames\":[199,200,201,202,203,204,205,206,207,208,209,210,211,212],\"bbox_format\":\"xyxy\",\"processed_frame_size\":{\"width\":640,\"height\":360},\"source_frame_size\":{\"width\":64,\"height\":48}}', NULL, '[199,200,201,202,203,204,205,206,207,208,209,210,211,212]', 198, 6.6, 640, 360, '207376d7a18b8b267fd05889d3f3ae2bb120bf642b87fa19973297bfb7e2c7d5', 'verified', 'complete', NULL, '\"{\\\"x_min\\\":337.17913818359375,\\\"y_min\\\":57.08795166015625,\\\"x_max\\\":386.9716796875,\\\"y_max\\\":132.62188720703125}\"', '\"{\\\"remote_event_id\\\":\\\"09e04cc3-f788-4da5-a173-97d49b0accfd\\\",\\\"evidence_id\\\":\\\"72c09d74-0c66-4e53-9ec2-38cc6df80c1d\\\",\\\"event_code\\\":\\\"S3\\\",\\\"track_id\\\":8,\\\"event_frame_number\\\":198,\\\"source_bbox\\\":{\\\"x_min\\\":337.17913818359375,\\\"y_min\\\":57.08795166015625,\\\"x_max\\\":386.9716796875,\\\"y_max\\\":132.62188720703125},\\\"bbox_format\\\":\\\"xyxy\\\",\\\"rendered_bbox\\\":{\\\"x_min\\\":337.17913818359375,\\\"y_min\\\":57.08795166015625,\\\"x_max\\\":386.9716796875,\\\"y_max\\\":132.62188720703125},\\\"original_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"rendered_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"last_valid_detection_frame\\\":198,\\\"absence_frames\\\":5,\\\"SHA256\\\":\\\"207376d7a18b8b267fd05889d3f3ae2bb120bf642b87fa19973297bfb7e2c7d5\\\"}\"', NULL, NULL, '2026-12-12 21:36:31', '2026-12-12 23:31:35', '2026-12-12 23:31:35'),
(941, 923, 'S3', 'evidence/22/923_job_9ac762b6-8531-45cd-9184-42d8d29a426b_frame_000399_track_t7_S3_34b2b46d-e02e-4340-9658-235a2e48aeff.jpg', 'snapshot', 'trigger', 399, 384, '{\"x_min\":339.03460693359375,\"y_min\":56.87774658203125,\"x_max\":416.615966796875,\"y_max\":145.86863708496094}', '{\"trigger_frame_number\":399,\"trigger_timestamp\":13.3,\"last_detection_frame_number\":384,\"last_detection_timestamp\":12.8,\"last_detection_bbox\":{\"x_min\":339.03460693359375,\"y_min\":56.87774658203125,\"x_max\":416.615966796875,\"y_max\":145.86863708496094},\"absence_processed_frames\":5,\"absence_seconds\":0.5,\"absence_source_frames\":[385,386,387,388,389,390,391,392,393,394,395,396,397,398],\"bbox_format\":\"xyxy\",\"processed_frame_size\":{\"width\":640,\"height\":360},\"source_frame_size\":{\"width\":64,\"height\":48}}', NULL, '[385,386,387,388,389,390,391,392,393,394,395,396,397,398]', 399, 13.3, 640, 360, '74dadfd2541bcb4950536c581c6922f9ad9db5fe4c71632863fefb5668721036', 'verified', 'complete', NULL, '\"{\\\"x_min\\\":339.03460693359375,\\\"y_min\\\":56.87774658203125,\\\"x_max\\\":416.615966796875,\\\"y_max\\\":145.86863708496094}\"', '\"{\\\"remote_event_id\\\":\\\"d744f20c-7bc1-4e7b-86cb-210b02594a73\\\",\\\"evidence_id\\\":\\\"34b2b46d-e02e-4340-9658-235a2e48aeff\\\",\\\"event_code\\\":\\\"S3\\\",\\\"track_id\\\":7,\\\"event_frame_number\\\":384,\\\"source_bbox\\\":{\\\"x_min\\\":339.03460693359375,\\\"y_min\\\":56.87774658203125,\\\"x_max\\\":416.615966796875,\\\"y_max\\\":145.86863708496094},\\\"bbox_format\\\":\\\"xyxy\\\",\\\"rendered_bbox\\\":{\\\"x_min\\\":339.03460693359375,\\\"y_min\\\":56.87774658203125,\\\"x_max\\\":416.615966796875,\\\"y_max\\\":145.86863708496094},\\\"original_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"rendered_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"last_valid_detection_frame\\\":384,\\\"absence_frames\\\":5,\\\"SHA256\\\":\\\"74dadfd2541bcb4950536c581c6922f9ad9db5fe4c71632863fefb5668721036\\\"}\"', NULL, NULL, '2026-12-12 21:36:31', '2026-12-12 23:31:35', '2026-12-12 23:31:35'),
(942, 923, 'S3', 'evidence/22/923_job_9ac762b6-8531-45cd-9184-42d8d29a426b_frame_000384_track_t7_S3_6efeb652-af4b-4e9b-96c7-22b43edde26c.jpg', 'snapshot', 'last_detected', 399, 384, '{\"x_min\":339.03460693359375,\"y_min\":56.87774658203125,\"x_max\":416.615966796875,\"y_max\":145.86863708496094}', '{\"trigger_frame_number\":399,\"trigger_timestamp\":13.3,\"last_detection_frame_number\":384,\"last_detection_timestamp\":12.8,\"last_detection_bbox\":{\"x_min\":339.03460693359375,\"y_min\":56.87774658203125,\"x_max\":416.615966796875,\"y_max\":145.86863708496094},\"absence_processed_frames\":5,\"absence_seconds\":0.5,\"absence_source_frames\":[385,386,387,388,389,390,391,392,393,394,395,396,397,398],\"bbox_format\":\"xyxy\",\"processed_frame_size\":{\"width\":640,\"height\":360},\"source_frame_size\":{\"width\":64,\"height\":48}}', NULL, '[385,386,387,388,389,390,391,392,393,394,395,396,397,398]', 384, 12.8, 640, 360, '261dac4f7d2f75351cd567c52fb4c64a6766886c0ded7b0fd46798766c41af37', 'verified', 'complete', NULL, '\"{\\\"x_min\\\":339.03460693359375,\\\"y_min\\\":56.87774658203125,\\\"x_max\\\":416.615966796875,\\\"y_max\\\":145.86863708496094}\"', '\"{\\\"remote_event_id\\\":\\\"d744f20c-7bc1-4e7b-86cb-210b02594a73\\\",\\\"evidence_id\\\":\\\"6efeb652-af4b-4e9b-96c7-22b43edde26c\\\",\\\"event_code\\\":\\\"S3\\\",\\\"track_id\\\":7,\\\"event_frame_number\\\":384,\\\"source_bbox\\\":{\\\"x_min\\\":339.03460693359375,\\\"y_min\\\":56.87774658203125,\\\"x_max\\\":416.615966796875,\\\"y_max\\\":145.86863708496094},\\\"bbox_format\\\":\\\"xyxy\\\",\\\"rendered_bbox\\\":{\\\"x_min\\\":339.03460693359375,\\\"y_min\\\":56.87774658203125,\\\"x_max\\\":416.615966796875,\\\"y_max\\\":145.86863708496094},\\\"original_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"rendered_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"last_valid_detection_frame\\\":384,\\\"absence_frames\\\":5,\\\"SHA256\\\":\\\"261dac4f7d2f75351cd567c52fb4c64a6766886c0ded7b0fd46798766c41af37\\\"}\"', NULL, NULL, '2026-12-12 21:36:31', '2026-12-12 23:31:35', '2026-12-12 23:31:35'),
(943, 924, 'S3', 'evidence/22/924_job_9ac762b6-8531-45cd-9184-42d8d29a426b_frame_000399_track_t9_S3_2cbfd766-b476-4554-82b6-f92c09307f84.jpg', 'snapshot', 'trigger', 399, 384, '{\"x_min\":338.64178466796875,\"y_min\":56.61054992675781,\"x_max\":382.67510986328125,\"y_max\":127.41743469238281}', '{\"trigger_frame_number\":399,\"trigger_timestamp\":13.3,\"last_detection_frame_number\":384,\"last_detection_timestamp\":12.8,\"last_detection_bbox\":{\"x_min\":338.64178466796875,\"y_min\":56.61054992675781,\"x_max\":382.67510986328125,\"y_max\":127.41743469238281},\"absence_processed_frames\":5,\"absence_seconds\":0.5,\"absence_source_frames\":[385,386,387,388,389,390,391,392,393,394,395,396,397,398],\"bbox_format\":\"xyxy\",\"processed_frame_size\":{\"width\":640,\"height\":360},\"source_frame_size\":{\"width\":64,\"height\":48}}', NULL, '[385,386,387,388,389,390,391,392,393,394,395,396,397,398]', 399, 13.3, 640, 360, '7d805709a7fe41b53a711b9d05f119db67eb37544f97f1ff4fdcb8617902859a', 'verified', 'complete', NULL, '\"{\\\"x_min\\\":338.64178466796875,\\\"y_min\\\":56.61054992675781,\\\"x_max\\\":382.67510986328125,\\\"y_max\\\":127.41743469238281}\"', '\"{\\\"remote_event_id\\\":\\\"afa7befa-c168-46bd-88ed-ab203b9e803c\\\",\\\"evidence_id\\\":\\\"2cbfd766-b476-4554-82b6-f92c09307f84\\\",\\\"event_code\\\":\\\"S3\\\",\\\"track_id\\\":9,\\\"event_frame_number\\\":384,\\\"source_bbox\\\":{\\\"x_min\\\":338.64178466796875,\\\"y_min\\\":56.61054992675781,\\\"x_max\\\":382.67510986328125,\\\"y_max\\\":127.41743469238281},\\\"bbox_format\\\":\\\"xyxy\\\",\\\"rendered_bbox\\\":{\\\"x_min\\\":338.64178466796875,\\\"y_min\\\":56.61054992675781,\\\"x_max\\\":382.67510986328125,\\\"y_max\\\":127.41743469238281},\\\"original_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"rendered_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"last_valid_detection_frame\\\":384,\\\"absence_frames\\\":5,\\\"SHA256\\\":\\\"7d805709a7fe41b53a711b9d05f119db67eb37544f97f1ff4fdcb8617902859a\\\"}\"', NULL, NULL, '2026-12-12 21:36:32', '2026-12-12 23:31:35', '2026-12-12 23:31:35'),
(944, 924, 'S3', 'evidence/22/924_job_9ac762b6-8531-45cd-9184-42d8d29a426b_frame_000384_track_t9_S3_928564d9-0f19-4ef7-b708-7a657d01d133.jpg', 'snapshot', 'last_detected', 399, 384, '{\"x_min\":338.64178466796875,\"y_min\":56.61054992675781,\"x_max\":382.67510986328125,\"y_max\":127.41743469238281}', '{\"trigger_frame_number\":399,\"trigger_timestamp\":13.3,\"last_detection_frame_number\":384,\"last_detection_timestamp\":12.8,\"last_detection_bbox\":{\"x_min\":338.64178466796875,\"y_min\":56.61054992675781,\"x_max\":382.67510986328125,\"y_max\":127.41743469238281},\"absence_processed_frames\":5,\"absence_seconds\":0.5,\"absence_source_frames\":[385,386,387,388,389,390,391,392,393,394,395,396,397,398],\"bbox_format\":\"xyxy\",\"processed_frame_size\":{\"width\":640,\"height\":360},\"source_frame_size\":{\"width\":64,\"height\":48}}', NULL, '[385,386,387,388,389,390,391,392,393,394,395,396,397,398]', 384, 12.8, 640, 360, 'faa3892ef8c23c286a8b4ae72506f484463c62381f0aaa3cc16a81d8d3318f99', 'verified', 'complete', NULL, '\"{\\\"x_min\\\":338.64178466796875,\\\"y_min\\\":56.61054992675781,\\\"x_max\\\":382.67510986328125,\\\"y_max\\\":127.41743469238281}\"', '\"{\\\"remote_event_id\\\":\\\"afa7befa-c168-46bd-88ed-ab203b9e803c\\\",\\\"evidence_id\\\":\\\"928564d9-0f19-4ef7-b708-7a657d01d133\\\",\\\"event_code\\\":\\\"S3\\\",\\\"track_id\\\":9,\\\"event_frame_number\\\":384,\\\"source_bbox\\\":{\\\"x_min\\\":338.64178466796875,\\\"y_min\\\":56.61054992675781,\\\"x_max\\\":382.67510986328125,\\\"y_max\\\":127.41743469238281},\\\"bbox_format\\\":\\\"xyxy\\\",\\\"rendered_bbox\\\":{\\\"x_min\\\":338.64178466796875,\\\"y_min\\\":56.61054992675781,\\\"x_max\\\":382.67510986328125,\\\"y_max\\\":127.41743469238281},\\\"original_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"rendered_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"last_valid_detection_frame\\\":384,\\\"absence_frames\\\":5,\\\"SHA256\\\":\\\"faa3892ef8c23c286a8b4ae72506f484463c62381f0aaa3cc16a81d8d3318f99\\\"}\"', NULL, NULL, '2026-12-12 21:36:32', '2026-12-12 23:31:35', '2026-12-12 23:31:35'),
(945, 925, 'S3', 'evidence/22/925_job_9ac762b6-8531-45cd-9184-42d8d29a426b_frame_000684_track_t11_S3_9cf21e48-f1f6-4534-b343-72e4c96429ac.jpg', 'snapshot', 'trigger', 684, 669, '{\"x_min\":327.32086181640625,\"y_min\":64.85737609863281,\"x_max\":378.38116455078125,\"y_max\":131.9727783203125}', '{\"trigger_frame_number\":684,\"trigger_timestamp\":22.8,\"last_detection_frame_number\":669,\"last_detection_timestamp\":22.3,\"last_detection_bbox\":{\"x_min\":327.32086181640625,\"y_min\":64.85737609863281,\"x_max\":378.38116455078125,\"y_max\":131.9727783203125},\"absence_processed_frames\":5,\"absence_seconds\":0.5,\"absence_source_frames\":[670,671,672,673,674,675,676,677,678,679,680,681,682,683],\"bbox_format\":\"xyxy\",\"processed_frame_size\":{\"width\":640,\"height\":360},\"source_frame_size\":{\"width\":64,\"height\":48}}', NULL, '[670,671,672,673,674,675,676,677,678,679,680,681,682,683]', 684, 22.8, 640, 360, '4721c4be059380c6efa35c682d57a21be115fa7dbf6cacc07f3dd0280dabb747', 'verified', 'complete', NULL, '\"{\\\"x_min\\\":327.32086181640625,\\\"y_min\\\":64.85737609863281,\\\"x_max\\\":378.38116455078125,\\\"y_max\\\":131.9727783203125}\"', '\"{\\\"remote_event_id\\\":\\\"47096db1-37d0-410a-aa20-44bb98dafd64\\\",\\\"evidence_id\\\":\\\"9cf21e48-f1f6-4534-b343-72e4c96429ac\\\",\\\"event_code\\\":\\\"S3\\\",\\\"track_id\\\":11,\\\"event_frame_number\\\":669,\\\"source_bbox\\\":{\\\"x_min\\\":327.32086181640625,\\\"y_min\\\":64.85737609863281,\\\"x_max\\\":378.38116455078125,\\\"y_max\\\":131.9727783203125},\\\"bbox_format\\\":\\\"xyxy\\\",\\\"rendered_bbox\\\":{\\\"x_min\\\":327.32086181640625,\\\"y_min\\\":64.85737609863281,\\\"x_max\\\":378.38116455078125,\\\"y_max\\\":131.9727783203125},\\\"original_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"rendered_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"last_valid_detection_frame\\\":669,\\\"absence_frames\\\":5,\\\"SHA256\\\":\\\"4721c4be059380c6efa35c682d57a21be115fa7dbf6cacc07f3dd0280dabb747\\\"}\"', NULL, NULL, '2026-12-12 21:36:32', '2026-12-12 23:31:35', '2026-12-12 23:31:35'),
(946, 925, 'S3', 'evidence/22/925_job_9ac762b6-8531-45cd-9184-42d8d29a426b_frame_000669_track_t11_S3_410b84bd-7bbd-4de9-8851-c124992f18dd.jpg', 'snapshot', 'last_detected', 684, 669, '{\"x_min\":327.32086181640625,\"y_min\":64.85737609863281,\"x_max\":378.38116455078125,\"y_max\":131.9727783203125}', '{\"trigger_frame_number\":684,\"trigger_timestamp\":22.8,\"last_detection_frame_number\":669,\"last_detection_timestamp\":22.3,\"last_detection_bbox\":{\"x_min\":327.32086181640625,\"y_min\":64.85737609863281,\"x_max\":378.38116455078125,\"y_max\":131.9727783203125},\"absence_processed_frames\":5,\"absence_seconds\":0.5,\"absence_source_frames\":[670,671,672,673,674,675,676,677,678,679,680,681,682,683],\"bbox_format\":\"xyxy\",\"processed_frame_size\":{\"width\":640,\"height\":360},\"source_frame_size\":{\"width\":64,\"height\":48}}', NULL, '[670,671,672,673,674,675,676,677,678,679,680,681,682,683]', 669, 22.3, 640, 360, '87696073215732e1b2e39f366235df0894dca4e387e884e6f892f2da8a1e07e2', 'verified', 'complete', NULL, '\"{\\\"x_min\\\":327.32086181640625,\\\"y_min\\\":64.85737609863281,\\\"x_max\\\":378.38116455078125,\\\"y_max\\\":131.9727783203125}\"', '\"{\\\"remote_event_id\\\":\\\"47096db1-37d0-410a-aa20-44bb98dafd64\\\",\\\"evidence_id\\\":\\\"410b84bd-7bbd-4de9-8851-c124992f18dd\\\",\\\"event_code\\\":\\\"S3\\\",\\\"track_id\\\":11,\\\"event_frame_number\\\":669,\\\"source_bbox\\\":{\\\"x_min\\\":327.32086181640625,\\\"y_min\\\":64.85737609863281,\\\"x_max\\\":378.38116455078125,\\\"y_max\\\":131.9727783203125},\\\"bbox_format\\\":\\\"xyxy\\\",\\\"rendered_bbox\\\":{\\\"x_min\\\":327.32086181640625,\\\"y_min\\\":64.85737609863281,\\\"x_max\\\":378.38116455078125,\\\"y_max\\\":131.9727783203125},\\\"original_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"rendered_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"last_valid_detection_frame\\\":669,\\\"absence_frames\\\":5,\\\"SHA256\\\":\\\"87696073215732e1b2e39f366235df0894dca4e387e884e6f892f2da8a1e07e2\\\"}\"', NULL, NULL, '2026-12-12 21:36:32', '2026-12-12 23:31:35', '2026-12-12 23:31:35'),
(947, 926, 'D3', 'evidence/34/926_job_1a4a9f72-84c8-49fa-887e-fc3f9856e3ab_frame_000000_track_t1_D3_78caa170-c83a-4c79-9163-3b6a2b175845.jpg', 'snapshot', 'trigger', 0, NULL, '{\"x_min\":249.9306640625,\"y_min\":113.38308715820312,\"x_max\":421.444580078125,\"y_max\":247.71548461914062}', NULL, NULL, NULL, 0, 0, 640, 360, 'a67b598aca5c5d82bec7355be3af6329c46adbb1c21274b408c6d41937340563', 'verified', 'complete', NULL, '\"{\\\"x_min\\\":249.9306640625,\\\"y_min\\\":113.38308715820312,\\\"x_max\\\":421.444580078125,\\\"y_max\\\":247.71548461914062}\"', '\"{\\\"remote_event_id\\\":\\\"5bc4de12-127b-4336-aaf9-c0ee32a53e33\\\",\\\"evidence_id\\\":\\\"78caa170-c83a-4c79-9163-3b6a2b175845\\\",\\\"event_code\\\":\\\"D3\\\",\\\"track_id\\\":1,\\\"event_frame_number\\\":0,\\\"source_bbox\\\":{\\\"x_min\\\":249.9306640625,\\\"y_min\\\":113.38308715820312,\\\"x_max\\\":421.444580078125,\\\"y_max\\\":247.71548461914062},\\\"bbox_format\\\":\\\"xyxy\\\",\\\"rendered_bbox\\\":{\\\"x_min\\\":249.9306640625,\\\"y_min\\\":113.38308715820312,\\\"x_max\\\":421.444580078125,\\\"y_max\\\":247.71548461914062},\\\"original_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"rendered_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"last_valid_detection_frame\\\":null,\\\"absence_frames\\\":null,\\\"SHA256\\\":\\\"a67b598aca5c5d82bec7355be3af6329c46adbb1c21274b408c6d41937340563\\\"}\"', NULL, NULL, '2026-12-13 03:36:08', '2026-12-13 03:36:08', NULL),
(948, 927, 'D3', 'evidence/34/927_job_1a4a9f72-84c8-49fa-887e-fc3f9856e3ab_frame_000090_track_t1_D3_a18c1b69-9d26-42a7-bab9-54828237e9cb.jpg', 'snapshot', 'trigger', 90, NULL, '{\"x_min\":269.92315673828125,\"y_min\":103.86859130859375,\"x_max\":420.41497802734375,\"y_max\":249.25238037109375}', NULL, NULL, NULL, 90, 3, 640, 360, '5638071da0e76960025f405a58c26771fb43265e7b8ea75bb0b85bd29e4298e0', 'verified', 'complete', NULL, '\"{\\\"x_min\\\":269.92315673828125,\\\"y_min\\\":103.86859130859375,\\\"x_max\\\":420.41497802734375,\\\"y_max\\\":249.25238037109375}\"', '\"{\\\"remote_event_id\\\":\\\"8353dbb4-8783-474f-9d32-8a89549d9ebf\\\",\\\"evidence_id\\\":\\\"a18c1b69-9d26-42a7-bab9-54828237e9cb\\\",\\\"event_code\\\":\\\"D3\\\",\\\"track_id\\\":1,\\\"event_frame_number\\\":90,\\\"source_bbox\\\":{\\\"x_min\\\":269.92315673828125,\\\"y_min\\\":103.86859130859375,\\\"x_max\\\":420.41497802734375,\\\"y_max\\\":249.25238037109375},\\\"bbox_format\\\":\\\"xyxy\\\",\\\"rendered_bbox\\\":{\\\"x_min\\\":269.92315673828125,\\\"y_min\\\":103.86859130859375,\\\"x_max\\\":420.41497802734375,\\\"y_max\\\":249.25238037109375},\\\"original_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"rendered_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"last_valid_detection_frame\\\":null,\\\"absence_frames\\\":null,\\\"SHA256\\\":\\\"5638071da0e76960025f405a58c26771fb43265e7b8ea75bb0b85bd29e4298e0\\\"}\"', NULL, NULL, '2026-12-13 03:36:08', '2026-12-13 03:36:08', NULL),
(949, 928, 'D3', 'evidence/34/928_job_1a4a9f72-84c8-49fa-887e-fc3f9856e3ab_frame_000180_track_t1_D3_c84b2aec-b2aa-49cc-830b-542aff222682.jpg', 'snapshot', 'trigger', 180, NULL, '{\"x_min\":313.5127258300781,\"y_min\":103.790771484375,\"x_max\":421.4129943847656,\"y_max\":243.68276977539062}', NULL, NULL, NULL, 180, 6, 640, 360, '154799e89e2bf97d6720c38386aa3b439b06c0c16a9165e82b2c9e86522c330c', 'verified', 'complete', NULL, '\"{\\\"x_min\\\":313.5127258300781,\\\"y_min\\\":103.790771484375,\\\"x_max\\\":421.4129943847656,\\\"y_max\\\":243.68276977539062}\"', '\"{\\\"remote_event_id\\\":\\\"f736e09e-f357-419e-b1d9-900dddba25d2\\\",\\\"evidence_id\\\":\\\"c84b2aec-b2aa-49cc-830b-542aff222682\\\",\\\"event_code\\\":\\\"D3\\\",\\\"track_id\\\":1,\\\"event_frame_number\\\":180,\\\"source_bbox\\\":{\\\"x_min\\\":313.5127258300781,\\\"y_min\\\":103.790771484375,\\\"x_max\\\":421.4129943847656,\\\"y_max\\\":243.68276977539062},\\\"bbox_format\\\":\\\"xyxy\\\",\\\"rendered_bbox\\\":{\\\"x_min\\\":313.5127258300781,\\\"y_min\\\":103.790771484375,\\\"x_max\\\":421.4129943847656,\\\"y_max\\\":243.68276977539062},\\\"original_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"rendered_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"last_valid_detection_frame\\\":null,\\\"absence_frames\\\":null,\\\"SHA256\\\":\\\"154799e89e2bf97d6720c38386aa3b439b06c0c16a9165e82b2c9e86522c330c\\\"}\"', NULL, NULL, '2026-12-13 03:36:08', '2026-12-13 03:36:08', NULL),
(950, 929, 'D2', 'evidence/34/929_job_1a4a9f72-84c8-49fa-887e-fc3f9856e3ab_frame_000225_track_t1_D2_334e1df8-ff18-4083-915d-cf499f8c9830.jpg', 'snapshot', 'trigger', 225, NULL, '{\"x_min\":314.640380859375,\"y_min\":108.50756072998047,\"x_max\":421.02117919921875,\"y_max\":244.1279296875}', NULL, NULL, NULL, 225, 7.5, 640, 360, 'f06188847a9089a84a14446d12ca6db2cfa2c6b5ca62551ff7224f9cfa8de20b', 'verified', 'complete', NULL, '\"{\\\"x_min\\\":314.640380859375,\\\"y_min\\\":108.50756072998047,\\\"x_max\\\":421.02117919921875,\\\"y_max\\\":244.1279296875}\"', '\"{\\\"remote_event_id\\\":\\\"3e88618c-ddc8-4cba-bf39-be175fc10ae8\\\",\\\"evidence_id\\\":\\\"334e1df8-ff18-4083-915d-cf499f8c9830\\\",\\\"event_code\\\":\\\"D2\\\",\\\"track_id\\\":1,\\\"event_frame_number\\\":225,\\\"source_bbox\\\":{\\\"x_min\\\":314.640380859375,\\\"y_min\\\":108.50756072998047,\\\"x_max\\\":421.02117919921875,\\\"y_max\\\":244.1279296875},\\\"bbox_format\\\":\\\"xyxy\\\",\\\"rendered_bbox\\\":{\\\"x_min\\\":314.640380859375,\\\"y_min\\\":108.50756072998047,\\\"x_max\\\":421.02117919921875,\\\"y_max\\\":244.1279296875},\\\"original_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"rendered_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"last_valid_detection_frame\\\":null,\\\"absence_frames\\\":null,\\\"SHA256\\\":\\\"f06188847a9089a84a14446d12ca6db2cfa2c6b5ca62551ff7224f9cfa8de20b\\\"}\"', NULL, NULL, '2026-12-13 03:36:08', '2026-12-13 03:36:08', NULL);
INSERT INTO `event_evidence` (`id`, `detection_event_id`, `event_type`, `file_path`, `file_type`, `render_mode`, `trigger_frame_number`, `last_detection_frame_number`, `last_detection_bbox_json`, `two_frame_evidence_json`, `presence_valid_detection_frame`, `absence_source_frames_json`, `frame_number`, `captured_at_seconds`, `width`, `height`, `checksum_sha256`, `integrity_status`, `completeness_status`, `missing_reason`, `bbox_json`, `debug_json`, `file_checksum`, `archived_at`, `created_at`, `updated_at`, `deleted_at`) VALUES
(951, 930, 'D2', 'evidence/34/930_job_1a4a9f72-84c8-49fa-887e-fc3f9856e3ab_frame_000255_track_t1_D2_8e95d88c-004a-42a0-881c-e4929934780a.jpg', 'snapshot', 'trigger', 255, NULL, '{\"x_min\":314.818359375,\"y_min\":114.67483520507812,\"x_max\":420.9488525390625,\"y_max\":258.54083251953125}', NULL, NULL, NULL, 255, 8.5, 640, 360, '4822ac2455f4188363a24bae7c75b387c422d8a181e72289cb862a577e275832', 'verified', 'complete', NULL, '\"{\\\"x_min\\\":314.818359375,\\\"y_min\\\":114.67483520507812,\\\"x_max\\\":420.9488525390625,\\\"y_max\\\":258.54083251953125}\"', '\"{\\\"remote_event_id\\\":\\\"08918df5-6372-4799-9cac-713be1d41464\\\",\\\"evidence_id\\\":\\\"8e95d88c-004a-42a0-881c-e4929934780a\\\",\\\"event_code\\\":\\\"D2\\\",\\\"track_id\\\":1,\\\"event_frame_number\\\":255,\\\"source_bbox\\\":{\\\"x_min\\\":314.818359375,\\\"y_min\\\":114.67483520507812,\\\"x_max\\\":420.9488525390625,\\\"y_max\\\":258.54083251953125},\\\"bbox_format\\\":\\\"xyxy\\\",\\\"rendered_bbox\\\":{\\\"x_min\\\":314.818359375,\\\"y_min\\\":114.67483520507812,\\\"x_max\\\":420.9488525390625,\\\"y_max\\\":258.54083251953125},\\\"original_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"rendered_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"last_valid_detection_frame\\\":null,\\\"absence_frames\\\":null,\\\"SHA256\\\":\\\"4822ac2455f4188363a24bae7c75b387c422d8a181e72289cb862a577e275832\\\"}\"', NULL, NULL, '2026-12-13 03:36:08', '2026-12-13 03:36:08', NULL),
(952, 933, 'S3', 'evidence/34/933_job_1a4a9f72-84c8-49fa-887e-fc3f9856e3ab_frame_000204_track_t8_S3_43d5d8c2-5468-4d1d-9e84-43b52c6d5f8c.jpg', 'snapshot', 'trigger', 204, 189, '{\"x_min\":369.201416015625,\"y_min\":95.98892211914062,\"x_max\":398.7872314453125,\"y_max\":117.82894897460938}', '{\"trigger_frame_number\":204,\"trigger_timestamp\":6.8,\"last_detection_frame_number\":189,\"last_detection_timestamp\":6.3,\"last_detection_bbox\":{\"x_min\":369.201416015625,\"y_min\":95.98892211914062,\"x_max\":398.7872314453125,\"y_max\":117.82894897460938},\"absence_processed_frames\":5,\"absence_seconds\":0.5,\"absence_source_frames\":[190,191,192,193,194,195,196,197,198,199,200,201,202,203],\"bbox_format\":\"xyxy\",\"processed_frame_size\":{\"width\":640,\"height\":360},\"source_frame_size\":{\"width\":64,\"height\":48}}', NULL, '[190,191,192,193,194,195,196,197,198,199,200,201,202,203]', 204, 6.8, 640, 360, 'e20b4148ffd8c4be453999c01c69aea806b2927865c8a45ed2a6d912a0223eab', 'verified', 'complete', NULL, '\"{\\\"x_min\\\":369.201416015625,\\\"y_min\\\":95.98892211914062,\\\"x_max\\\":398.7872314453125,\\\"y_max\\\":117.82894897460938}\"', '\"{\\\"remote_event_id\\\":\\\"da447e98-0b62-4a41-8566-5c1e5b876797\\\",\\\"evidence_id\\\":\\\"43d5d8c2-5468-4d1d-9e84-43b52c6d5f8c\\\",\\\"event_code\\\":\\\"S3\\\",\\\"track_id\\\":8,\\\"event_frame_number\\\":189,\\\"source_bbox\\\":{\\\"x_min\\\":369.201416015625,\\\"y_min\\\":95.98892211914062,\\\"x_max\\\":398.7872314453125,\\\"y_max\\\":117.82894897460938},\\\"bbox_format\\\":\\\"xyxy\\\",\\\"rendered_bbox\\\":{\\\"x_min\\\":369.201416015625,\\\"y_min\\\":95.98892211914062,\\\"x_max\\\":398.7872314453125,\\\"y_max\\\":117.82894897460938},\\\"original_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"rendered_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"last_valid_detection_frame\\\":189,\\\"absence_frames\\\":5,\\\"SHA256\\\":\\\"e20b4148ffd8c4be453999c01c69aea806b2927865c8a45ed2a6d912a0223eab\\\"}\"', NULL, NULL, '2026-12-13 03:36:08', '2026-12-13 03:36:08', NULL),
(953, 933, 'S3', 'evidence/34/933_job_1a4a9f72-84c8-49fa-887e-fc3f9856e3ab_frame_000189_track_t8_S3_b58662a1-214c-498b-9730-07373e54200e.jpg', 'snapshot', 'last_detected', 204, 189, '{\"x_min\":369.201416015625,\"y_min\":95.98892211914062,\"x_max\":398.7872314453125,\"y_max\":117.82894897460938}', '{\"trigger_frame_number\":204,\"trigger_timestamp\":6.8,\"last_detection_frame_number\":189,\"last_detection_timestamp\":6.3,\"last_detection_bbox\":{\"x_min\":369.201416015625,\"y_min\":95.98892211914062,\"x_max\":398.7872314453125,\"y_max\":117.82894897460938},\"absence_processed_frames\":5,\"absence_seconds\":0.5,\"absence_source_frames\":[190,191,192,193,194,195,196,197,198,199,200,201,202,203],\"bbox_format\":\"xyxy\",\"processed_frame_size\":{\"width\":640,\"height\":360},\"source_frame_size\":{\"width\":64,\"height\":48}}', NULL, '[190,191,192,193,194,195,196,197,198,199,200,201,202,203]', 189, 6.3, 640, 360, 'ab09efe343b08f78b9b28968f7e36e34eb286872dfc938e8a762e50d9537b681', 'verified', 'complete', NULL, '\"{\\\"x_min\\\":369.201416015625,\\\"y_min\\\":95.98892211914062,\\\"x_max\\\":398.7872314453125,\\\"y_max\\\":117.82894897460938}\"', '\"{\\\"remote_event_id\\\":\\\"da447e98-0b62-4a41-8566-5c1e5b876797\\\",\\\"evidence_id\\\":\\\"b58662a1-214c-498b-9730-07373e54200e\\\",\\\"event_code\\\":\\\"S3\\\",\\\"track_id\\\":8,\\\"event_frame_number\\\":189,\\\"source_bbox\\\":{\\\"x_min\\\":369.201416015625,\\\"y_min\\\":95.98892211914062,\\\"x_max\\\":398.7872314453125,\\\"y_max\\\":117.82894897460938},\\\"bbox_format\\\":\\\"xyxy\\\",\\\"rendered_bbox\\\":{\\\"x_min\\\":369.201416015625,\\\"y_min\\\":95.98892211914062,\\\"x_max\\\":398.7872314453125,\\\"y_max\\\":117.82894897460938},\\\"original_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"rendered_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"last_valid_detection_frame\\\":189,\\\"absence_frames\\\":5,\\\"SHA256\\\":\\\"ab09efe343b08f78b9b28968f7e36e34eb286872dfc938e8a762e50d9537b681\\\"}\"', NULL, NULL, '2026-12-13 03:36:09', '2026-12-13 03:36:09', NULL),
(954, 934, 'S3', 'evidence/34/934_job_1a4a9f72-84c8-49fa-887e-fc3f9856e3ab_frame_000252_track_t3_S3_915e8eb5-2e79-4b06-9840-2cbef72a5c13.jpg', 'snapshot', 'trigger', 252, 237, '{\"x_min\":232.57672119140625,\"y_min\":62.723480224609375,\"x_max\":284.02362060546875,\"y_max\":121.2852783203125}', '{\"trigger_frame_number\":252,\"trigger_timestamp\":8.4,\"last_detection_frame_number\":237,\"last_detection_timestamp\":7.9,\"last_detection_bbox\":{\"x_min\":232.57672119140625,\"y_min\":62.723480224609375,\"x_max\":284.02362060546875,\"y_max\":121.2852783203125},\"absence_processed_frames\":5,\"absence_seconds\":0.5,\"absence_source_frames\":[238,239,240,241,242,243,244,245,246,247,248,249,250,251],\"bbox_format\":\"xyxy\",\"processed_frame_size\":{\"width\":640,\"height\":360},\"source_frame_size\":{\"width\":64,\"height\":48}}', NULL, '[238,239,240,241,242,243,244,245,246,247,248,249,250,251]', 252, 8.4, 640, 360, '2c5ad23b9a497b7b9c616dd6643294aeaa1a64061aff8f8cdbd1b2a8a20a2e69', 'verified', 'complete', NULL, '\"{\\\"x_min\\\":232.57672119140625,\\\"y_min\\\":62.723480224609375,\\\"x_max\\\":284.02362060546875,\\\"y_max\\\":121.2852783203125}\"', '\"{\\\"remote_event_id\\\":\\\"9a33467b-7fc9-4cf9-896c-601d0027f1a0\\\",\\\"evidence_id\\\":\\\"915e8eb5-2e79-4b06-9840-2cbef72a5c13\\\",\\\"event_code\\\":\\\"S3\\\",\\\"track_id\\\":3,\\\"event_frame_number\\\":237,\\\"source_bbox\\\":{\\\"x_min\\\":232.57672119140625,\\\"y_min\\\":62.723480224609375,\\\"x_max\\\":284.02362060546875,\\\"y_max\\\":121.2852783203125},\\\"bbox_format\\\":\\\"xyxy\\\",\\\"rendered_bbox\\\":{\\\"x_min\\\":232.57672119140625,\\\"y_min\\\":62.723480224609375,\\\"x_max\\\":284.02362060546875,\\\"y_max\\\":121.2852783203125},\\\"original_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"rendered_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"last_valid_detection_frame\\\":237,\\\"absence_frames\\\":5,\\\"SHA256\\\":\\\"2c5ad23b9a497b7b9c616dd6643294aeaa1a64061aff8f8cdbd1b2a8a20a2e69\\\"}\"', NULL, NULL, '2026-12-13 03:36:09', '2026-12-13 03:36:09', NULL),
(955, 934, 'S3', 'evidence/34/934_job_1a4a9f72-84c8-49fa-887e-fc3f9856e3ab_frame_000237_track_t3_S3_5a721a37-4169-491c-bf23-ca8e22193f54.jpg', 'snapshot', 'last_detected', 252, 237, '{\"x_min\":232.57672119140625,\"y_min\":62.723480224609375,\"x_max\":284.02362060546875,\"y_max\":121.2852783203125}', '{\"trigger_frame_number\":252,\"trigger_timestamp\":8.4,\"last_detection_frame_number\":237,\"last_detection_timestamp\":7.9,\"last_detection_bbox\":{\"x_min\":232.57672119140625,\"y_min\":62.723480224609375,\"x_max\":284.02362060546875,\"y_max\":121.2852783203125},\"absence_processed_frames\":5,\"absence_seconds\":0.5,\"absence_source_frames\":[238,239,240,241,242,243,244,245,246,247,248,249,250,251],\"bbox_format\":\"xyxy\",\"processed_frame_size\":{\"width\":640,\"height\":360},\"source_frame_size\":{\"width\":64,\"height\":48}}', NULL, '[238,239,240,241,242,243,244,245,246,247,248,249,250,251]', 237, 7.9, 640, 360, '628fc3ef0b714a29a27ede790b6ed725b61baab47b0ac02bb139ed9ed784fc2b', 'verified', 'complete', NULL, '\"{\\\"x_min\\\":232.57672119140625,\\\"y_min\\\":62.723480224609375,\\\"x_max\\\":284.02362060546875,\\\"y_max\\\":121.2852783203125}\"', '\"{\\\"remote_event_id\\\":\\\"9a33467b-7fc9-4cf9-896c-601d0027f1a0\\\",\\\"evidence_id\\\":\\\"5a721a37-4169-491c-bf23-ca8e22193f54\\\",\\\"event_code\\\":\\\"S3\\\",\\\"track_id\\\":3,\\\"event_frame_number\\\":237,\\\"source_bbox\\\":{\\\"x_min\\\":232.57672119140625,\\\"y_min\\\":62.723480224609375,\\\"x_max\\\":284.02362060546875,\\\"y_max\\\":121.2852783203125},\\\"bbox_format\\\":\\\"xyxy\\\",\\\"rendered_bbox\\\":{\\\"x_min\\\":232.57672119140625,\\\"y_min\\\":62.723480224609375,\\\"x_max\\\":284.02362060546875,\\\"y_max\\\":121.2852783203125},\\\"original_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"rendered_frame_size\\\":{\\\"width\\\":640,\\\"height\\\":360},\\\"last_valid_detection_frame\\\":237,\\\"absence_frames\\\":5,\\\"SHA256\\\":\\\"628fc3ef0b714a29a27ede790b6ed725b61baab47b0ac02bb139ed9ed784fc2b\\\"}\"', NULL, NULL, '2026-12-13 03:36:10', '2026-12-13 03:36:10', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `exam_rooms`
--

CREATE TABLE `exam_rooms` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(150) NOT NULL,
  `building` varchar(150) DEFAULT NULL,
  `capacity` int(11) DEFAULT NULL,
  `camera_position_notes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `exam_rooms`
--

INSERT INTO `exam_rooms` (`id`, `name`, `building`, `capacity`, `camera_position_notes`, `created_at`, `updated_at`, `deleted_at`) VALUES
(1, 'Final Exam Hall Room Level - 1', 'IIT Building', 40, '', '2026-09-07 02:48:37', '2026-10-26 03:25:26', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `exam_sessions`
--

CREATE TABLE `exam_sessions` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `exam_room_id` bigint(20) UNSIGNED DEFAULT NULL,
  `name` varchar(200) NOT NULL,
  `status` enum('pending','active','completed','cancelled') NOT NULL DEFAULT 'pending',
  `started_at` datetime DEFAULT NULL,
  `ended_at` datetime DEFAULT NULL,
  `created_by` bigint(20) UNSIGNED NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `exam_sessions`
--

INSERT INTO `exam_sessions` (`id`, `exam_room_id`, `name`, `status`, `started_at`, `ended_at`, `created_by`, `created_at`, `updated_at`, `deleted_at`) VALUES
(1, 1, '2nd Semester Final Exam', 'active', NULL, NULL, 1, '2026-09-07 02:50:14', '2026-09-07 02:50:14', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `failed_jobs`
--

CREATE TABLE `failed_jobs` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `uuid` varchar(255) NOT NULL,
  `connection` text NOT NULL,
  `queue` text NOT NULL,
  `payload` longtext NOT NULL,
  `exception` longtext NOT NULL,
  `failed_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `incident_groups`
--

CREATE TABLE `incident_groups` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `exam_session_id` bigint(20) UNSIGNED NOT NULL,
  `analysis_job_id` bigint(20) UNSIGNED NOT NULL,
  `event_type` varchar(10) NOT NULL,
  `temporary_track_id` int(11) DEFAULT NULL,
  `grouping_key` char(64) NOT NULL,
  `grouping_config_version` varchar(50) NOT NULL DEFAULT 'incident-grouping-v1',
  `started_at_frame` int(11) DEFAULT NULL,
  `ended_at_frame` int(11) DEFAULT NULL,
  `started_at_seconds` double DEFAULT NULL,
  `ended_at_seconds` double DEFAULT NULL,
  `raw_event_count` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `evidence_quality` enum('high','medium','low','insufficient') NOT NULL DEFAULT 'insufficient',
  `review_priority` enum('high','medium','low') NOT NULL DEFAULT 'low',
  `priority_reasons` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`priority_reasons`)),
  `best_evidence_id` bigint(20) UNSIGNED DEFAULT NULL,
  `review_status` enum('pending','partially_reviewed','reviewed') NOT NULL DEFAULT 'pending',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `incident_groups`
--

INSERT INTO `incident_groups` (`id`, `exam_session_id`, `analysis_job_id`, `event_type`, `temporary_track_id`, `grouping_key`, `grouping_config_version`, `started_at_frame`, `ended_at_frame`, `started_at_seconds`, `ended_at_seconds`, `raw_event_count`, `evidence_quality`, `review_priority`, `priority_reasons`, `best_evidence_id`, `review_status`, `created_at`, `updated_at`) VALUES
(21, 1, 18, 'D3', NULL, '0d453fb1cbb0a9418ea555243e84382b0d38f05b77aee438d31cdd95260c4c40', 'incident-grouping-v1', 0, 651, 0, 21.7, 6, 'medium', 'low', '[\"informational_scene_observation\"]', NULL, 'pending', '2026-12-09 02:00:21', '2026-12-09 02:00:21'),
(22, 1, 18, 'S3', 6, 'f689c305473e7bc4d9a80058f6bce5225da899671e5bdd0eb505ae60e1c93fde', 'incident-grouping-v1', 123, 138, 4.1, 4.6, 1, 'low', 'low', '[\"diagnostic_tracking_state\"]', NULL, 'pending', '2026-12-09 02:00:21', '2026-12-09 02:00:21'),
(23, 1, 18, 'S3', 5, '13b019a663542164a7697419c34169cc683b9cd0e3460a32e2acae73c6edab95', 'incident-grouping-v1', 126, 141, 4.2, 4.7, 1, 'low', 'low', '[\"diagnostic_tracking_state\"]', NULL, 'pending', '2026-12-09 02:00:21', '2026-12-09 02:00:21'),
(24, 1, 18, 'S3', 8, 'f2bbd9455030499bb3093e1ad1f29998ef91ec5cd21c3d0303a3171320d69484', 'incident-grouping-v1', 198, 213, 6.6, 7.1, 1, 'low', 'low', '[\"diagnostic_tracking_state\"]', NULL, 'pending', '2026-12-09 02:00:21', '2026-12-09 02:00:21'),
(25, 1, 18, 'S3', 7, '887416bb0e9f4741d7c3f5edcd65aac755bd7f522e42088dd8acc6c76f80b672', 'incident-grouping-v1', 384, 684, 12.8, 22.8, 2, 'low', 'low', '[\"diagnostic_tracking_state\"]', NULL, 'pending', '2026-12-09 02:00:21', '2026-12-09 02:00:21'),
(26, 1, 18, 'S3', 9, 'cce5848722bac7a0baf58c8430222c03b6ced8ea9323dde6f9ea3422f6a627ac', 'incident-grouping-v1', 384, 399, 12.8, 13.3, 1, 'low', 'low', '[\"diagnostic_tracking_state\"]', NULL, 'pending', '2026-12-09 02:00:21', '2026-12-09 02:00:21'),
(27, 1, 18, 'S3', 10, 'ca7776d227c92c6fbbecd599f41fc976979c3209237e68af9594759aaf1a3533', 'incident-grouping-v1', 444, 459, 14.8, 15.3, 1, 'low', 'low', '[\"diagnostic_tracking_state\"]', NULL, 'pending', '2026-12-09 02:00:21', '2026-12-09 02:00:21'),
(28, 1, 19, 'S3', 1, 'efd81f1bda0aef63cb812af10189da63c5ad6ebb7f5f726cbb407651bd62a4e7', 'incident-grouping-v1', 42, 57, 1.4, 1.9, 1, 'low', 'low', '[\"diagnostic_tracking_state\"]', 925, 'pending', '2026-12-09 21:38:23', '2026-12-09 21:38:23'),
(29, 1, 19, 'S3', 2, 'e77282a4d702c71db74c095d967c53b16d31c8e3561cdb8a4825679b695ec056', 'incident-grouping-v1', 78, 93, 2.6, 3.1, 1, 'low', 'low', '[\"diagnostic_tracking_state\"]', 927, 'pending', '2026-12-09 21:38:23', '2026-12-09 21:38:23'),
(30, 1, 22, 'D3', NULL, '24629b988058d789f6c37a3a77275141969b7fc17594e2bd69f20a6daa416e85', 'incident-grouping-v1', 0, 651, 0, 21.7, 6, 'medium', 'low', '[\"informational_scene_observation\"]', 929, 'pending', '2026-12-12 21:36:32', '2026-12-12 21:36:32'),
(31, 1, 22, 'S3', 6, '3d36d718851aa45a4e525ccb6a4b2e4b39ee5886bcbed28499c261c5246ce0c3', 'incident-grouping-v1', 123, 138, 4.1, 4.6, 1, 'low', 'low', '[\"diagnostic_tracking_state\"]', 935, 'pending', '2026-12-12 21:36:32', '2026-12-12 21:36:32'),
(32, 1, 22, 'S3', 5, '498c1e1a3e8cfea1ee382822f08b21d7067006a8145ccb363b0046cc79789471', 'incident-grouping-v1', 126, 141, 4.2, 4.7, 1, 'low', 'low', '[\"diagnostic_tracking_state\"]', 937, 'pending', '2026-12-12 21:36:32', '2026-12-12 21:36:32'),
(33, 1, 22, 'S3', 8, '33cc101d1301b3bc20476dbc32bfac82a821c6f2b2e1a9af20c0e2497f3015a6', 'incident-grouping-v1', 198, 213, 6.6, 7.1, 1, 'low', 'low', '[\"diagnostic_tracking_state\"]', 939, 'pending', '2026-12-12 21:36:32', '2026-12-12 21:36:32'),
(34, 1, 22, 'S3', 7, 'ef8a1292b5b8fccb87c3fcf7e76e108a4c1abb43e08b6c8eed4f1bc7ffccc410', 'incident-grouping-v1', 384, 399, 12.8, 13.3, 1, 'low', 'low', '[\"diagnostic_tracking_state\"]', 941, 'pending', '2026-12-12 21:36:32', '2026-12-12 21:36:32'),
(35, 1, 22, 'S3', 9, 'faaed8e7ef79eec0691c37a645a056120a32b1000ed1bcbd32b8dcb6d31b589d', 'incident-grouping-v1', 384, 399, 12.8, 13.3, 1, 'low', 'low', '[\"diagnostic_tracking_state\"]', 943, 'pending', '2026-12-12 21:36:32', '2026-12-12 21:36:32'),
(36, 1, 22, 'S3', 11, '05637a80083205ccb39a69917d02da7b33791d940dae339323b2452fb7cbd3c4', 'incident-grouping-v1', 669, 684, 22.3, 22.8, 1, 'low', 'low', '[\"diagnostic_tracking_state\"]', 945, 'pending', '2026-12-12 21:36:32', '2026-12-12 21:36:32'),
(37, 1, 34, 'D3', NULL, 'aafa6e2242a944c1bfebfffcaafacf6ebfd08f859e1b7cef34b8410b9cd14c6b', 'incident-grouping-v1', 0, 180, 0, 6, 3, 'medium', 'low', '[\"informational_scene_observation\"]', 947, 'pending', '2026-12-13 03:36:10', '2026-12-13 03:36:10'),
(38, 1, 34, 'S3', 7, '9a6276a4f00f87f1e3bfa85cf0d22225bf6bc4fe1d2d9bae05873fd100633e30', 'incident-grouping-v1', 48, 63, 1.6, 2.1, 1, 'insufficient', 'low', '[\"diagnostic_tracking_state\"]', NULL, 'pending', '2026-12-13 03:36:10', '2026-12-13 03:36:10'),
(39, 1, 34, 'S3', 5, '81c834db2af1b8f0db19dd13de350f6b6026dae6211928eae4cc296b6484bef2', 'incident-grouping-v1', 54, 72, 1.8, 2.4, 1, 'insufficient', 'low', '[\"diagnostic_tracking_state\"]', NULL, 'pending', '2026-12-13 03:36:10', '2026-12-13 03:36:10'),
(40, 1, 34, 'S3', 8, 'e3d95492933855c52cf96af52de5b0a375308a7576805713aa2546a5f31c8ae3', 'incident-grouping-v1', 189, 204, 6.3, 6.8, 1, 'low', 'low', '[\"diagnostic_tracking_state\"]', 952, 'pending', '2026-12-13 03:36:10', '2026-12-13 03:36:10'),
(41, 1, 34, 'D2', 1, 'e248546319cdbb15b97f8099acf4a05bedf0a46260b646c9be6d2793d01563d2', 'incident-grouping-v1', 225, 255, 7.5, 8.5, 2, 'medium', 'medium', '[\"medium_evidence_quality\"]', 950, 'pending', '2026-12-13 03:36:10', '2026-12-13 03:36:10'),
(42, 1, 34, 'S3', 3, 'dad81ac10688722b0549eb563057fd89039ccb4c02fe1a8d7219eac148e1529f', 'incident-grouping-v1', 237, 252, 7.9, 8.4, 1, 'low', 'low', '[\"diagnostic_tracking_state\"]', 954, 'pending', '2026-12-13 03:36:10', '2026-12-13 03:36:10');

-- --------------------------------------------------------

--
-- Table structure for table `jobs`
--

CREATE TABLE `jobs` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `queue` varchar(255) NOT NULL,
  `payload` longtext NOT NULL,
  `attempts` tinyint(3) UNSIGNED NOT NULL,
  `reserved_at` int(10) UNSIGNED DEFAULT NULL,
  `available_at` int(10) UNSIGNED NOT NULL,
  `created_at` int(10) UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `job_batches`
--

CREATE TABLE `job_batches` (
  `id` varchar(255) NOT NULL,
  `name` varchar(255) NOT NULL,
  `total_jobs` int(11) NOT NULL,
  `pending_jobs` int(11) NOT NULL,
  `failed_jobs` int(11) NOT NULL,
  `failed_job_ids` longtext NOT NULL,
  `options` mediumtext DEFAULT NULL,
  `cancelled_at` int(11) DEFAULT NULL,
  `created_at` int(11) NOT NULL,
  `finished_at` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `login_security_events`
--

CREATE TABLE `login_security_events` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `normalized_email` varchar(255) DEFAULT NULL,
  `normalized_ip` varchar(45) DEFAULT NULL,
  `event_type` enum('failed_attempt','pair_block','ip_block','unblock','trusted_network_add') NOT NULL,
  `attempt_count` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `first_failure` timestamp NULL DEFAULT NULL,
  `last_failure` timestamp NULL DEFAULT NULL,
  `blocked_until` timestamp NULL DEFAULT NULL,
  `user_agent_hash` varchar(64) DEFAULT NULL,
  `resolution` varchar(100) DEFAULT NULL,
  `unblocked_by` bigint(20) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `login_security_events`
--

INSERT INTO `login_security_events` (`id`, `normalized_email`, `normalized_ip`, `event_type`, `attempt_count`, `first_failure`, `last_failure`, `blocked_until`, `user_agent_hash`, `resolution`, `unblocked_by`, `created_at`, `updated_at`) VALUES
(1, 'admin@example.com', '127.0.0.1', 'failed_attempt', 1, '2026-12-09 22:27:29', '2026-12-09 22:27:29', NULL, 'ac628f4cfda1bcac1aa445ee899b5f1385b4ffff94a36e6c4923a865bb69cfc6', NULL, NULL, '2026-12-09 22:27:29', '2026-12-09 22:27:29'),
(2, 'admin@example.com', '127.0.0.1', 'unblock', 0, NULL, NULL, NULL, NULL, 'manual_unblock', NULL, NULL, '2026-12-09 23:54:29');

-- --------------------------------------------------------

--
-- Table structure for table `migrations`
--

CREATE TABLE `migrations` (
  `id` int(10) UNSIGNED NOT NULL,
  `migration` varchar(255) NOT NULL,
  `batch` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `migrations`
--

INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES
(1, '0001_01_01_000000_create_users_table', 1),
(2, '0001_01_01_000001_create_cache_table', 1),
(3, '0001_01_01_000002_create_jobs_table', 1),
(4, '2026_08_30_132716_create_phase5_foundation_tables', 1),
(5, '2026_08_30_134430_add_remote_job_fields_to_analysis_jobs', 1),
(6, '2026_08_30_144216_add_is_active_to_model_versions', 1),
(7, '2026_08_30_150539_add_soft_deletes_to_analysis_jobs', 1),
(8, '2026_08_30_160000_add_deleted_at_to_video_assets_table', 1),
(9, '2026_09_06_000001_add_v2_event_taxonomy', 1),
(10, '2026_09_06_000002_add_soft_deletes_and_v2_management', 1),
(11, '2026_09_06_094126_add_soft_deletes_to_rooms_sessions_users', 2),
(12, '2026_09_09_000001_add_evidence_debug_fields', 3),
(13, '2026_09_09_000002_add_temporal_evidence_fields', 3),
(14, '2026_09_09_081629_add_reliability_fields', 3),
(15, '2026_10_26_140134_create_login_security_events_table', 4),
(16, '2026_09_23_000001_add_soft_deletes_to_model_versions', 5),
(17, '2026_12_09_000001_create_incident_groups', 6),
(18, '2026_12_09_000002_add_remote_event_id_to_detection_events', 7),
(19, '2026_12_13_000000_add_submission_tracking_to_analysis_jobs', 8);

-- --------------------------------------------------------

--
-- Table structure for table `model_versions`
--

CREATE TABLE `model_versions` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(100) NOT NULL,
  `version` varchar(50) NOT NULL,
  `weight_filename` varchar(255) NOT NULL,
  `checksum_sha256` varchar(64) NOT NULL,
  `class_list` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`class_list`)),
  `training_dataset_version` varchar(100) DEFAULT NULL,
  `image_size` int(11) DEFAULT NULL,
  `license` varchar(50) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `source_url` varchar(500) DEFAULT NULL,
  `framework_versions` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`framework_versions`)),
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `model_versions`
--

INSERT INTO `model_versions` (`id`, `name`, `version`, `weight_filename`, `checksum_sha256`, `class_list`, `training_dataset_version`, `image_size`, `license`, `is_active`, `source_url`, `framework_versions`, `created_at`, `updated_at`, `deleted_at`) VALUES
(1, 'yolo11n.pt', 'v1', 'yolo11n.pt', '0ebbc80d4a7680d14987a577cd21342b65ecfd94632bd9a8da63ae6417644ee1', '\"[\\\"person\\\",\\\"cell phone\\\"]\"', NULL, NULL, 'AGPL-3.0', 1, NULL, NULL, '2026-09-07 02:46:27', '2026-09-07 02:46:27', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `password_reset_tokens`
--

CREATE TABLE `password_reset_tokens` (
  `email` varchar(255) NOT NULL,
  `token` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `permissions`
--

CREATE TABLE `permissions` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(150) NOT NULL,
  `group` varchar(100) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `permissions`
--

INSERT INTO `permissions` (`id`, `name`, `group`, `created_at`, `updated_at`) VALUES
(1, 'manage_rooms', 'rooms', '2026-09-06 03:44:07', '2026-09-06 03:44:07'),
(2, 'manage_sessions', 'sessions', '2026-09-06 03:44:07', '2026-09-06 03:44:07'),
(3, 'manage_cameras', 'cameras', '2026-09-06 03:44:07', '2026-09-06 03:44:07'),
(4, 'upload_recordings', 'recordings', '2026-09-06 03:44:07', '2026-09-06 03:44:07'),
(5, 'view_evidence', 'evidence', '2026-09-06 03:44:07', '2026-09-06 03:44:07'),
(6, 'review_events', 'events', '2026-09-06 03:44:07', '2026-09-06 03:44:07'),
(7, 'export_reports', 'reports', '2026-09-06 03:44:07', '2026-09-06 03:44:07'),
(8, 'view_audit_logs', 'audit', '2026-09-06 03:44:07', '2026-09-06 03:44:07'),
(9, 'manage_users', 'users', '2026-09-06 03:44:07', '2026-09-06 03:44:07'),
(10, 'manage_models', 'models', '2026-09-06 03:44:07', '2026-09-06 03:44:07'),
(11, 'view_metrics', 'metrics', '2026-09-06 03:44:07', '2026-09-06 03:44:07');

-- --------------------------------------------------------

--
-- Table structure for table `permission_role`
--

CREATE TABLE `permission_role` (
  `role_id` bigint(20) UNSIGNED NOT NULL,
  `permission_id` bigint(20) UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `permission_role`
--

INSERT INTO `permission_role` (`role_id`, `permission_id`) VALUES
(1, 1),
(1, 2),
(1, 3),
(1, 4),
(1, 5),
(1, 6),
(1, 7),
(1, 8),
(1, 9),
(1, 10),
(1, 11),
(2, 1),
(2, 2),
(2, 3),
(2, 4),
(2, 5),
(2, 7),
(2, 11),
(3, 5),
(3, 11),
(4, 5),
(4, 6),
(5, 5),
(5, 8),
(5, 11);

-- --------------------------------------------------------

--
-- Table structure for table `processing_metrics`
--

CREATE TABLE `processing_metrics` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `analysis_job_id` bigint(20) UNSIGNED NOT NULL,
  `source_fps` double DEFAULT NULL,
  `processing_fps` double DEFAULT NULL,
  `detection_latency_ms` double DEFAULT NULL,
  `end_to_end_alert_latency_ms` double DEFAULT NULL,
  `cpu_percent` double DEFAULT NULL,
  `memory_mb` double DEFAULT NULL,
  `gpu_percent` double DEFAULT NULL,
  `dropped_frames` int(11) NOT NULL DEFAULT 0,
  `suppressed_duplicate_count` int(11) NOT NULL DEFAULT 0,
  `evidence_save_success` int(11) NOT NULL DEFAULT 0,
  `evidence_save_failure` int(11) NOT NULL DEFAULT 0,
  `incomplete_evidence_count` int(11) NOT NULL DEFAULT 0,
  `hash_verification_failures` int(11) NOT NULL DEFAULT 0,
  `queue_size` int(11) DEFAULT NULL,
  `reconnect_count` int(11) NOT NULL DEFAULT 0,
  `job_duration_seconds` double DEFAULT NULL,
  `video_duration_to_processing_ratio` double DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `processing_metrics`
--

INSERT INTO `processing_metrics` (`id`, `analysis_job_id`, `source_fps`, `processing_fps`, `detection_latency_ms`, `end_to_end_alert_latency_ms`, `cpu_percent`, `memory_mb`, `gpu_percent`, `dropped_frames`, `suppressed_duplicate_count`, `evidence_save_success`, `evidence_save_failure`, `incomplete_evidence_count`, `hash_verification_failures`, `queue_size`, `reconnect_count`, `job_duration_seconds`, `video_duration_to_processing_ratio`, `created_at`, `updated_at`) VALUES
(11, 18, 30, 4.2851807179119, 195.00792284549, NULL, 468, 468, NULL, 461, 0, 0, 0, 0, 0, NULL, 0, 53.906711339951, NULL, '2026-12-09 02:00:21', '2026-12-09 02:00:21'),
(12, 19, 30, 8.5510072087291, 96.04934586419, NULL, 585, 585, NULL, 180, 0, 0, 0, 0, 0, NULL, 0, 10.525075912476, NULL, '2026-12-09 21:38:23', '2026-12-09 21:38:23'),
(13, 22, 30, 11.264076738618, 60.032657730631, NULL, 367, 367, NULL, 461, 0, 0, 0, 0, 0, NULL, 0, 20.507672786713, NULL, '2026-12-12 21:36:32', '2026-12-12 21:36:32'),
(14, 23, NULL, 10.862058680193, 1620.7523345947, NULL, NULL, NULL, NULL, 1800, 0, 0, 0, 0, 0, NULL, 0, 166.034, NULL, '2026-12-12 23:26:24', '2026-12-12 23:27:51'),
(15, 24, NULL, 8.4283027562433, 74.033975601196, NULL, NULL, NULL, NULL, 1509, 0, 0, 0, 0, 0, NULL, 0, 141.43, NULL, '2026-12-12 23:30:25', '2026-12-12 23:30:25'),
(16, 25, NULL, 14.406890837638, 30.570268630981, NULL, NULL, NULL, NULL, 89, 0, 0, 0, 0, 0, NULL, 0, 8.046, NULL, '2026-12-12 23:43:48', '2026-12-12 23:43:48'),
(17, 26, NULL, 13.919719293922, 28.892517089844, NULL, NULL, NULL, NULL, 49, 0, 0, 0, 0, 0, NULL, 0, 5.259, NULL, '2026-12-12 23:43:54', '2026-12-12 23:43:54'),
(18, 27, NULL, 9.9099840946958, 67.232131958008, NULL, NULL, NULL, NULL, 131, 0, 0, 0, 0, 0, NULL, 0, 23.696, NULL, '2026-12-13 00:11:11', '2026-12-13 00:11:11'),
(19, 28, NULL, 9.3113318817927, 164.40963745117, NULL, NULL, NULL, NULL, 116, 0, 0, 0, 0, 0, NULL, 0, 15.433, NULL, '2026-12-13 00:11:44', '2026-12-13 00:11:44'),
(20, 29, NULL, 12.453582177004, 64.809799194336, NULL, NULL, NULL, NULL, 383, 0, 0, 0, 0, 0, NULL, 0, 32.661, NULL, '2026-12-13 00:13:26', '2026-12-13 00:13:26'),
(21, 30, NULL, 13.702239918828, 79.371690750122, NULL, NULL, NULL, NULL, 0, 0, 0, 0, 0, 0, NULL, 0, 354.705, NULL, '2026-12-13 02:13:57', '2026-12-13 02:13:57'),
(22, 31, NULL, 14.599968572412, 87.589025497437, NULL, NULL, NULL, NULL, 0, 0, 0, 0, 0, 0, NULL, 0, 12.988, NULL, '2026-12-13 03:00:16', '2026-12-13 03:00:16'),
(23, 32, NULL, 12.887419461794, 65.796613693237, NULL, NULL, NULL, NULL, 0, 0, 0, 0, 0, 0, NULL, 0, 4.284, NULL, '2026-12-13 03:00:20', '2026-12-13 03:00:20'),
(24, 33, NULL, 7.7065146625689, 30.357360839844, NULL, NULL, NULL, NULL, 0, 0, 0, 0, 0, 0, NULL, 0, 4.132, NULL, '2026-12-13 03:35:17', '2026-12-13 03:35:17'),
(25, 34, 30, 5.28489210297, 166.06685055627, NULL, 297, 297, NULL, 180, 0, 0, 0, 0, 0, NULL, 0, 17.029675960541, NULL, '2026-12-13 03:36:10', '2026-12-13 03:36:10');

-- --------------------------------------------------------

--
-- Table structure for table `retention_actions`
--

CREATE TABLE `retention_actions` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `actor_id` bigint(20) UNSIGNED DEFAULT NULL,
  `action` enum('scheduled','executed','failed') NOT NULL,
  `target_type` varchar(100) NOT NULL,
  `target_id` varchar(100) NOT NULL,
  `scheduled_at` datetime DEFAULT NULL,
  `executed_at` datetime DEFAULT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `review_decisions`
--

CREATE TABLE `review_decisions` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `detection_event_id` bigint(20) UNSIGNED NOT NULL,
  `exam_session_id` bigint(20) UNSIGNED NOT NULL,
  `reviewed_by` bigint(20) UNSIGNED NOT NULL,
  `decision` enum('confirmed_suspicious','dismissed_normal','needs_further_review') NOT NULL,
  `note` varchar(500) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `review_decisions`
--

INSERT INTO `review_decisions` (`id`, `detection_event_id`, `exam_session_id`, `reviewed_by`, `decision`, `note`, `created_at`) VALUES
(7, 912, 1, 1, 'needs_further_review', 'Cheated', '2026-12-10 03:52:31');

-- --------------------------------------------------------

--
-- Table structure for table `roles`
--

CREATE TABLE `roles` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(100) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `roles`
--

INSERT INTO `roles` (`id`, `name`, `description`, `created_at`, `updated_at`) VALUES
(1, 'system_admin', 'System Administrator', '2026-09-06 03:44:07', '2026-09-06 03:44:07'),
(2, 'exam_admin', 'Exam Administrator', '2026-09-06 03:44:07', '2026-09-06 03:44:07'),
(3, 'invigilator', 'Invigilator', '2026-09-06 03:44:07', '2026-09-06 03:44:07'),
(4, 'reviewer', 'Reviewer', '2026-09-06 03:44:07', '2026-09-06 03:44:07'),
(5, 'auditor', 'Auditor', '2026-09-06 03:44:07', '2026-09-06 03:44:07');

-- --------------------------------------------------------

--
-- Table structure for table `role_user`
--

CREATE TABLE `role_user` (
  `role_id` bigint(20) UNSIGNED NOT NULL,
  `user_id` bigint(20) UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `role_user`
--

INSERT INTO `role_user` (`role_id`, `user_id`) VALUES
(1, 1),
(2, 2),
(2, 3),
(3, 4),
(4, 5),
(5, 6);

-- --------------------------------------------------------

--
-- Table structure for table `sessions`
--

CREATE TABLE `sessions` (
  `id` varchar(255) NOT NULL,
  `user_id` bigint(20) UNSIGNED DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `payload` longtext NOT NULL,
  `last_activity` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `sessions`
--

INSERT INTO `sessions` (`id`, `user_id`, `ip_address`, `user_agent`, `payload`, `last_activity`) VALUES
('085YeECCxXJK7WPqG7hiEXVixkOyIihLgKHduJi7', 1, '127.0.0.1', '', 'YTo0OntzOjY6Il90b2tlbiI7czo0MDoia0ZjSU5QRzhZeERRTzk5eXR1dkJJTWJZaU5CVlluZldsblN2SnV1aSI7czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6MzE6Imh0dHA6Ly8xMjcuMC4wLjE6ODAwMC9kYXNoYm9hcmQiO3M6NToicm91dGUiO3M6OToiZGFzaGJvYXJkIjt9czo2OiJfZmxhc2giO2E6Mjp7czozOiJvbGQiO2E6MDp7fXM6MzoibmV3IjthOjA6e319czo1MDoibG9naW5fd2ViXzU5YmEzNmFkZGMyYjJmOTQwMTU4MGYwMTRjN2Y1OGVhNGUzMDk4OWQiO2k6MTt9', 1797149222),
('4aAuODcxkf5Ars13auB8KNSeVBQ3lyzePnUFrh8C', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT; Windows NT 10.0; en-US) WindowsPowerShell/5.1.26100.10248', 'YTozOntzOjY6Il90b2tlbiI7czo0MDoiWkRETVRDZmN6dkRXbFFCempHYWo3b3BURkJGRU02OXVOaTEwMnU5dCI7czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6MjE6Imh0dHA6Ly8xMjcuMC4wLjE6ODAwMCI7czo1OiJyb3V0ZSI7Tjt9czo2OiJfZmxhc2giO2E6Mjp7czozOiJvbGQiO2E6MDp7fXM6MzoibmV3IjthOjA6e319fQ==', 1797154485),
('51QvpRJECiJdJjoAMvO8ZjpvEh6gKt4TfeXrZorz', 1, '127.0.0.1', 'python-requests/2.34.2', 'YTo0OntzOjY6Il90b2tlbiI7czo0MDoiQlpFeFhzMGRZMlBScXhxVHBscnFLWlU2anFIcFlERjhGeG5lUEtacCI7czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6NDU6Imh0dHA6Ly8xMjcuMC4wLjE6ODAwMC9hbmFseXNpcy1qb2JzLzM0L3JlcG9ydCI7czo1OiJyb3V0ZSI7czoxMjoicmVwb3J0cy5zaG93Ijt9czo2OiJfZmxhc2giO2E6Mjp7czozOiJvbGQiO2E6MDp7fXM6MzoibmV3IjthOjA6e319czo1MDoibG9naW5fd2ViXzU5YmEzNmFkZGMyYjJmOTQwMTU4MGYwMTRjN2Y1OGVhNGUzMDk4OWQiO2k6MTt9', 1797154572),
('5eMyrHzKTCV6vU5PFW17UdzfLE1ApzJTJO283QES', 1, '127.0.0.1', 'Python-urllib/3.14', 'YTo0OntzOjY6Il90b2tlbiI7czo0MDoiR0tRS0x6N1lJUnROcU5jMU5LZnI1MHJ0eXZHZzRtWEU0T0VDRHB5TyI7czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6MjY6Imh0dHA6Ly8xMjcuMC4wLjE6ODAwMC9saXZlIjtzOjU6InJvdXRlIjtzOjEwOiJsaXZlLmluZGV4Ijt9czo2OiJfZmxhc2giO2E6Mjp7czozOiJvbGQiO2E6MDp7fXM6MzoibmV3IjthOjA6e319czo1MDoibG9naW5fd2ViXzU5YmEzNmFkZGMyYjJmOTQwMTU4MGYwMTRjN2Y1OGVhNGUzMDk4OWQiO2k6MTt9', 1797139825),
('5GPp91NIfzOKUHrmH3SQ7lObAq83DEivFxicQ7MF', 1, '127.0.0.1', 'Python-urllib/3.14', 'YTo0OntzOjY6Il90b2tlbiI7czo0MDoieGY4Ymw5TmJFbWRLa1kxaTBsdVlseW1FUmJSRlZQT3ZUOFZQM3F2VyI7czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6MjY6Imh0dHA6Ly8xMjcuMC4wLjE6ODAwMC9saXZlIjtzOjU6InJvdXRlIjtzOjEwOiJsaXZlLmluZGV4Ijt9czo2OiJfZmxhc2giO2E6Mjp7czozOiJvbGQiO2E6MDp7fXM6MzoibmV3IjthOjA6e319czo1MDoibG9naW5fd2ViXzU5YmEzNmFkZGMyYjJmOTQwMTU4MGYwMTRjN2Y1OGVhNGUzMDk4OWQiO2k6MTt9', 1797139380),
('5qcGIalBWxLjbgA04ousFZnMrIXnCTBZR6SXv9u6', NULL, '127.0.0.1', 'curl/8.23.0', 'YTozOntzOjY6Il90b2tlbiI7czo0MDoiNnVkTnZ1NEo0a2NGT21yNDNRdWU5cjFHVFJ1TnZBU3YxOUhnQTFOMCI7czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6Njg6Imh0dHA6Ly8xMjcuMC4wLjEvYWlfY2xhc3Nyb29tX2NoZWF0X2RldGVjdGlvbi9kYXNoYm9hcmQvcHVibGljL2xvZ2luIjtzOjU6InJvdXRlIjtzOjU6ImxvZ2luIjt9czo2OiJfZmxhc2giO2E6Mjp7czozOiJvbGQiO2E6MDp7fXM6MzoibmV3IjthOjA6e319fQ==', 1797142950),
('7CFAkIGw2eoKbQcI0Zi1Kem18jgXCKjFFVbi0XAV', 1, '127.0.0.1', 'runtime-validation/1.0', 'YTo0OntzOjY6Il90b2tlbiI7czo0MDoiOXpjRERmTXNFcUg4b29oSlNYc0ljdExQWkd0YnJvVlBVeGRaSUo0WiI7czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6MjY6Imh0dHA6Ly8xMjcuMC4wLjE6ODAwMC9saXZlIjtzOjU6InJvdXRlIjtzOjEwOiJsaXZlLmluZGV4Ijt9czo2OiJfZmxhc2giO2E6Mjp7czozOiJvbGQiO2E6MDp7fXM6MzoibmV3IjthOjA6e319czo1MDoibG9naW5fd2ViXzU5YmEzNmFkZGMyYjJmOTQwMTU4MGYwMTRjN2Y1OGVhNGUzMDk4OWQiO2k6MTt9', 1797152420),
('8SL7W6fJacaxDj5bctO6rI43xkcXJWNTK5471FU9', NULL, '127.0.0.1', '', 'YTo0OntzOjY6Il90b2tlbiI7czo0MDoibGRCbFU5UlBERGpwMnBiRHNLVnVQbFZ5UWlZV0dJMFZWbElMcjdXYiI7czozOiJ1cmwiO2E6MTp7czo4OiJpbnRlbmRlZCI7czoyNjoiaHR0cDovLzEyNy4wLjAuMTo4MDAwL2xpdmUiO31zOjk6Il9wcmV2aW91cyI7YToyOntzOjM6InVybCI7czoyNjoiaHR0cDovLzEyNy4wLjAuMTo4MDAwL2xpdmUiO3M6NToicm91dGUiO3M6MTA6ImxpdmUuaW5kZXgiO31zOjY6Il9mbGFzaCI7YToyOntzOjM6Im9sZCI7YTowOnt9czozOiJuZXciO2E6MDp7fX19', 1797149221),
('8yzsNav0qKbRx2OUSkIzfpWHfDmevBJJO05M2VJc', 1, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/153.0.0.0 Safari/537.36', 'YTo0OntzOjY6Il90b2tlbiI7czo0MDoiT0xJaUhMM1JHeHF0WFJISVNSZ2tvQlpIbUVycXlQMlRycnM5RE93dSI7czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6MTExOiJodHRwOi8vMTI3LjAuMC4xL2FpX2NsYXNzcm9vbV9jaGVhdF9kZXRlY3Rpb24vZGFzaGJvYXJkL3B1YmxpYy9saXZlLzI3YWJlMjBjLWRiNGQtNGVlZC04ODI4LWFmYjg0N2JkN2U4OS9ldmVudHMiO3M6NToicm91dGUiO3M6MTE6ImxpdmUuZXZlbnRzIjt9czo2OiJfZmxhc2giO2E6Mjp7czozOiJvbGQiO2E6MDp7fXM6MzoibmV3IjthOjA6e319czo1MDoibG9naW5fd2ViXzU5YmEzNmFkZGMyYjJmOTQwMTU4MGYwMTRjN2Y1OGVhNGUzMDk4OWQiO2k6MTt9', 1797144362),
('agbJYNILsk3rNZ84GRilibo7sn7y3ajhUloTuDxk', 1, '127.0.0.1', 'curl/8.23.0', 'YTo0OntzOjY6Il90b2tlbiI7czo0MDoiWWpWMjU4ZkNZYXY0RVJKd0Y1UGt4TGVZV0pJbE1pVkszckthaEc1OSI7czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6MTEwOiJodHRwOi8vMTI3LjAuMC4xL2FpX2NsYXNzcm9vbV9jaGVhdF9kZXRlY3Rpb24vZGFzaGJvYXJkL3B1YmxpYy9saXZlL2QyMzA5YjU1LTExNzUtNDgzMS1hZWFiLWM0ZTczYzIyMjFlNS9mcmFtZSI7czo1OiJyb3V0ZSI7czoxMDoibGl2ZS5mcmFtZSI7fXM6NjoiX2ZsYXNoIjthOjI6e3M6Mzoib2xkIjthOjA6e31zOjM6Im5ldyI7YTowOnt9fXM6NTA6ImxvZ2luX3dlYl81OWJhMzZhZGRjMmIyZjk0MDE1ODBmMDE0YzdmNThlYTRlMzA5ODlkIjtpOjE7fQ==', 1797143767),
('B6tvtQ4OJfcBMZSQe8Fb6pur81wC6o1QzgArEUk1', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT; Windows NT 10.0; en-US) WindowsPowerShell/5.1.26100.10248', 'YTozOntzOjY6Il90b2tlbiI7czo0MDoiWGw4U05pV1FOWDNuTGdQTE1OZDE3dUNLdWFLbUNJQ3Y4Z1IzNGE5VSI7czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6Njg6Imh0dHA6Ly8xMjcuMC4wLjEvYWlfY2xhc3Nyb29tX2NoZWF0X2RldGVjdGlvbi9kYXNoYm9hcmQvcHVibGljL2xvZ2luIjtzOjU6InJvdXRlIjtzOjU6ImxvZ2luIjt9czo2OiJfZmxhc2giO2E6Mjp7czozOiJvbGQiO2E6MDp7fXM6MzoibmV3IjthOjA6e319fQ==', 1797151061),
('BT71TVHuZrZW2yWRgAVldWcjCqv9nGiGX0NWgKlI', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT; Windows NT 10.0; en-US) WindowsPowerShell/5.1.26100.10248', 'YTozOntzOjY6Il90b2tlbiI7czo0MDoidk53cjVCT212T3VwemxQSXJYSWtxQTVzVHh2blc0Q2hCUTBTMUpSdCI7czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6MjE6Imh0dHA6Ly8xMjcuMC4wLjE6ODAwMCI7czo1OiJyb3V0ZSI7Tjt9czo2OiJfZmxhc2giO2E6Mjp7czozOiJvbGQiO2E6MDp7fXM6MzoibmV3IjthOjA6e319fQ==', 1797152286),
('CQKn2T6gkNpMj8N3KFKavBvAAswKnzeIR3smNLj7', NULL, '127.0.0.1', '', 'YTo0OntzOjY6Il90b2tlbiI7czo0MDoieTI0MVM5M3dnUWNaOVVLamQ4MFNKUTN2M2RPRzJYSFFLQzhmejJuWCI7czozOiJ1cmwiO2E6MTp7czo4OiJpbnRlbmRlZCI7czoyNjoiaHR0cDovLzEyNy4wLjAuMTo4MDAwL2xpdmUiO31zOjk6Il9wcmV2aW91cyI7YToyOntzOjM6InVybCI7czoyNjoiaHR0cDovLzEyNy4wLjAuMTo4MDAwL2xpdmUiO3M6NToicm91dGUiO3M6MTA6ImxpdmUuaW5kZXgiO31zOjY6Il9mbGFzaCI7YToyOntzOjM6Im9sZCI7YTowOnt9czozOiJuZXciO2E6MDp7fX19', 1797149283),
('CvjoqhXAhNPGXUPPD9xHiYRjbJXcSMRwI5uul4FY', 1, '127.0.0.1', 'curl/8.23.0', 'YTo0OntzOjY6Il90b2tlbiI7czo0MDoiZm1IbEZtSlJYRGZWVzBSbFhLamRJbkMwVVkxNDJ6SHVoOWM0VVlpQiI7czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6Njg6Imh0dHA6Ly8xMjcuMC4wLjEvYWlfY2xhc3Nyb29tX2NoZWF0X2RldGVjdGlvbi9kYXNoYm9hcmQvcHVibGljL2xvZ2luIjtzOjU6InJvdXRlIjtzOjU6ImxvZ2luIjt9czo2OiJfZmxhc2giO2E6Mjp7czozOiJvbGQiO2E6MDp7fXM6MzoibmV3IjthOjA6e319czo1MDoibG9naW5fd2ViXzU5YmEzNmFkZGMyYjJmOTQwMTU4MGYwMTRjN2Y1OGVhNGUzMDk4OWQiO2k6MTt9', 1797144297),
('DaW9Wk5YepaCzTdm4WklJ1FznOf2MSSIn4mNb0ty', 1, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.150.0 Chrome/150.0.7871.250 Electron/43.8.13 Safari/537.36', 'YTo0OntzOjY6Il90b2tlbiI7czo0MDoiZ2NkNjJnWjVhYlE2dlZFaTAyVzJzNjdQUWJqVm9UdzFrUG1WaXo0VSI7czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6MzE6Imh0dHA6Ly8xMjcuMC4wLjE6ODAwMC9kYXNoYm9hcmQiO3M6NToicm91dGUiO3M6OToiZGFzaGJvYXJkIjt9czo2OiJfZmxhc2giO2E6Mjp7czozOiJvbGQiO2E6MDp7fXM6MzoibmV3IjthOjA6e319czo1MDoibG9naW5fd2ViXzU5YmEzNmFkZGMyYjJmOTQwMTU4MGYwMTRjN2Y1OGVhNGUzMDk4OWQiO2k6MTt9', 1797148438),
('E38StO6FpLCJS1ML3GtO0rFm9d2pAhP9v1Hx7DIh', 1, '127.0.0.1', 'Python-urllib/3.14', 'YTo1OntzOjY6Il90b2tlbiI7czo0MDoiaGJFdU9qZFVrbkJjNjNBTEExamhNaFZxT3JiOXl4dmVScEZFS1pGMCI7czozOiJ1cmwiO2E6MDp7fXM6OToiX3ByZXZpb3VzIjthOjI6e3M6MzoidXJsIjtzOjM3OiJodHRwOi8vMTI3LjAuMC4xOjgwMDAvYW5hbHlzaXMtam9icy8xIjtzOjU6InJvdXRlIjtzOjE4OiJhbmFseXNpcy1qb2JzLnNob3ciO31zOjY6Il9mbGFzaCI7YToyOntzOjM6Im9sZCI7YTowOnt9czozOiJuZXciO2E6MDp7fX1zOjUwOiJsb2dpbl93ZWJfNTliYTM2YWRkYzJiMmY5NDAxNTgwZjAxNGM3ZjU4ZWE0ZTMwOTg5ZCI7aToxO30=', 1797140692),
('E7jNbcSJKSDVmmWQriDFrHpr0FEyZZcUtTdpd2yW', 1, '127.0.0.1', 'Python-urllib/3.14', 'YTo0OntzOjY6Il90b2tlbiI7czo0MDoicXNpU1hlUWdKVndHa2U3RURJTmJBSWlwMk96NVFJT3ROY2hJdWdmayI7czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6NjM6Imh0dHA6Ly8xMjcuMC4wLjE6ODAwMC9saXZlLzAxODcyYTFjLTVkY2ItNGZmNS1hNTNhLWNjN2MxNDdkNDQ5MCI7czo1OiJyb3V0ZSI7czo5OiJsaXZlLnNob3ciO31zOjY6Il9mbGFzaCI7YToyOntzOjM6Im9sZCI7YTowOnt9czozOiJuZXciO2E6MDp7fX1zOjUwOiJsb2dpbl93ZWJfNTliYTM2YWRkYzJiMmY5NDAxNTgwZjAxNGM3ZjU4ZWE0ZTMwOTg5ZCI7aToxO30=', 1797139505),
('FOD436jMywoVhz30OsNpwXFqeTiHlWmKzxUyw9t0', 1, '127.0.0.1', '', 'YTo0OntzOjY6Il90b2tlbiI7czo0MDoic3N4N1d4WFNiREpOZVdHcWlGSkhQTVQxVnIzRDFLWm55bmxBU2NqMSI7czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6NzE6Imh0dHA6Ly8xMjcuMC4wLjE6ODAwMC9saXZlL2QwYTgwN2VlLWU0M2UtNGU1Mi1iYzBkLWE0MDZmNDMwYmU0NS9wcmV2aWV3IjtzOjU6InJvdXRlIjtzOjEyOiJsaXZlLnByZXZpZXciO31zOjY6Il9mbGFzaCI7YToyOntzOjM6Im9sZCI7YTowOnt9czozOiJuZXciO2E6MDp7fX1zOjUwOiJsb2dpbl93ZWJfNTliYTM2YWRkYzJiMmY5NDAxNTgwZjAxNGM3ZjU4ZWE0ZTMwOTg5ZCI7aToxO30=', 1797143224),
('IBSRL2ni5JzfuUaQ2g9AV2ZQwNDpaygTo3W2afyX', 1, '127.0.0.1', 'runtime-validation/1.0', 'YTo0OntzOjY6Il90b2tlbiI7czo0MDoiR0hleEJ4am80SXVQcjQ4YW1TMDVUNzhPT3RRbWpnZkt4enVhbTZBMCI7czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6MjY6Imh0dHA6Ly8xMjcuMC4wLjE6ODAwMC9saXZlIjtzOjU6InJvdXRlIjtzOjEwOiJsaXZlLmluZGV4Ijt9czo2OiJfZmxhc2giO2E6Mjp7czozOiJvbGQiO2E6MDp7fXM6MzoibmV3IjthOjA6e319czo1MDoibG9naW5fd2ViXzU5YmEzNmFkZGMyYjJmOTQwMTU4MGYwMTRjN2Y1OGVhNGUzMDk4OWQiO2k6MTt9', 1797152334),
('Itn6oBhXZxWTCQTNFG4bXO06XUnt88i0bWY0rBxS', 1, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', 'YTo0OntzOjY6Il90b2tlbiI7czo0MDoiVFl0REN0ZHVQZ3NqZUN6QThNbWh1MTFuZDJMTFpFeGtvU1BjbEZPdCI7czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6Mjc6Imh0dHA6Ly8xMjcuMC4wLjE6ODAwMC90cmFzaCI7czo1OiJyb3V0ZSI7czoxMToidHJhc2guaW5kZXgiO31zOjY6Il9mbGFzaCI7YToyOntzOjM6Im9sZCI7YTowOnt9czozOiJuZXciO2E6MDp7fX1zOjUwOiJsb2dpbl93ZWJfNTliYTM2YWRkYzJiMmY5NDAxNTgwZjAxNGM3ZjU4ZWE0ZTMwOTg5ZCI7aToxO30=', 1797140915),
('KCRaO67YiMO18TJnkRNeY1PFnE6xAWewdMQ5xIN2', 1, '127.0.0.1', 'runtime-validation/1.0', 'YTo0OntzOjY6Il90b2tlbiI7czo0MDoiak5WVDZsVXVVc0NrcGwydHprbWE3OENxNzF4R2NRTldBQzQ0d0dZeCI7czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6MjY6Imh0dHA6Ly8xMjcuMC4wLjE6ODAwMC9saXZlIjtzOjU6InJvdXRlIjtzOjEwOiJsaXZlLmluZGV4Ijt9czo2OiJfZmxhc2giO2E6Mjp7czozOiJvbGQiO2E6MDp7fXM6MzoibmV3IjthOjA6e319czo1MDoibG9naW5fd2ViXzU5YmEzNmFkZGMyYjJmOTQwMTU4MGYwMTRjN2Y1OGVhNGUzMDk4OWQiO2k6MTt9', 1797152354),
('kcXOqFg2aA3KXB6sqU3DHQB5fQDETAQzJ5ya01ZZ', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT; Windows NT 10.0; en-US) WindowsPowerShell/5.1.26100.10248', 'YTozOntzOjY6Il90b2tlbiI7czo0MDoibTVyVFZwdndIeTVhWUp4TU1kRjQ0TzNjT1NIZG40NnVSN2JseUxldCI7czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6MjE6Imh0dHA6Ly8xMjcuMC4wLjE6ODAwMCI7czo1OiJyb3V0ZSI7Tjt9czo2OiJfZmxhc2giO2E6Mjp7czozOiJvbGQiO2E6MDp7fXM6MzoibmV3IjthOjA6e319fQ==', 1797149241),
('M4aCs794niT8RJuQ8dUF1zwoA052A8Wdoaq1fOSx', NULL, '127.0.0.1', 'curl/8.23.0', 'YTozOntzOjY6Il90b2tlbiI7czo0MDoid2kxODNSU1VjMlBncDZmU2FLejZlcjdQak9zNDQyN21sdXB6YjhoMSI7czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6Mjc6Imh0dHA6Ly8xMjcuMC4wLjE6ODAwMC9sb2dpbiI7czo1OiJyb3V0ZSI7czo1OiJsb2dpbiI7fXM6NjoiX2ZsYXNoIjthOjI6e3M6Mzoib2xkIjthOjA6e31zOjM6Im5ldyI7YTowOnt9fX0=', 1797143172),
('NBz1sPMuCjdof064sjsamTUrhJ7sU6xA91AqNsdg', NULL, '127.0.0.1', 'curl/8.23.0', 'YTozOntzOjY6Il90b2tlbiI7czo0MDoieDhib3U0RjBMU3M2Tm4zRXZtVVBnNVVzS1pMNGEyWnYydDJWTDlDTCI7czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6MjE6Imh0dHA6Ly8xMjcuMC4wLjE6ODAwMCI7czo1OiJyb3V0ZSI7Tjt9czo2OiJfZmxhc2giO2E6Mjp7czozOiJvbGQiO2E6MDp7fXM6MzoibmV3IjthOjA6e319fQ==', 1797142928),
('nCOGOxfGeHL2ANqMclDpxnqD0XKaYM57lVQgNyTy', 1, '127.0.0.1', 'Python-urllib/3.14', 'YTo0OntzOjY6Il90b2tlbiI7czo0MDoiSVhaaDFYanNBYUVMVk43c2lOMURJaFN4Y2xlS0kwUk9ZemtUMDRtTiI7czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6MjY6Imh0dHA6Ly8xMjcuMC4wLjE6ODAwMC9saXZlIjtzOjU6InJvdXRlIjtzOjEwOiJsaXZlLmluZGV4Ijt9czo2OiJfZmxhc2giO2E6Mjp7czozOiJvbGQiO2E6MDp7fXM6MzoibmV3IjthOjA6e319czo1MDoibG9naW5fd2ViXzU5YmEzNmFkZGMyYjJmOTQwMTU4MGYwMTRjN2Y1OGVhNGUzMDk4OWQiO2k6MTt9', 1797140634),
('nNLSOKuKvEVihWO5dtRQDjA1qDghn0HuCjs7d2Es', 1, '127.0.0.1', 'Python-urllib/3.14', 'YTo0OntzOjY6Il90b2tlbiI7czo0MDoibWxSbmRIcVU3c3ZOc1dBVVp6SHQ0SklIT2VkRDJuNDJxNmxJOGRxNSI7czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6NDQ6Imh0dHA6Ly8xMjcuMC4wLjE6ODAwMC9hbmFseXNpcy1qb2JzLzEvcmVwb3J0IjtzOjU6InJvdXRlIjtzOjEyOiJyZXBvcnRzLnNob3ciO31zOjY6Il9mbGFzaCI7YToyOntzOjM6Im9sZCI7YTowOnt9czozOiJuZXciO2E6MDp7fX1zOjUwOiJsb2dpbl93ZWJfNTliYTM2YWRkYzJiMmY5NDAxNTgwZjAxNGM3ZjU4ZWE0ZTMwOTg5ZCI7aToxO30=', 1797140798),
('npGLz9Huh5fZa6JLd7YdMSnRTf9PWbpYFiLicv3v', NULL, '127.0.0.1', 'curl/8.23.0', 'YTozOntzOjY6Il90b2tlbiI7czo0MDoidm91RnBkQ3BoUjJKMDBuSnNZVHhmN3lCZ1RFRmF4QXJ6WXpkVVR2OCI7czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6Mjc6Imh0dHA6Ly8xMjcuMC4wLjE6ODAwMC9sb2dpbiI7czo1OiJyb3V0ZSI7czo1OiJsb2dpbiI7fXM6NjoiX2ZsYXNoIjthOjI6e3M6Mzoib2xkIjthOjA6e31zOjM6Im5ldyI7YTowOnt9fX0=', 1797142942),
('oH1i5lKKetjxtwGJgH7fLQov5G7TozgR0dcMwoaM', 1, '127.0.0.1', '', 'YTo1OntzOjY6Il90b2tlbiI7czo0MDoiWDViQnI5dlJJRnZxdldSYUdEdEE0NGRmczJiOXFlZjBvWXR6VGJObCI7czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6NjM6Imh0dHA6Ly8xMjcuMC4wLjE6ODAwMC9saXZlLzI0YmUxZjlmLTAyNGMtNDUxMi04N2U4LWI0NmM4YTVjYTcwOCI7czo1OiJyb3V0ZSI7czo5OiJsaXZlLnNob3ciO31zOjY6Il9mbGFzaCI7YToyOntzOjM6Im9sZCI7YToxOntpOjA7czo3OiJzdWNjZXNzIjt9czozOiJuZXciO2E6MDp7fX1zOjUwOiJsb2dpbl93ZWJfNTliYTM2YWRkYzJiMmY5NDAxNTgwZjAxNGM3ZjU4ZWE0ZTMwOTg5ZCI7aToxO3M6Nzoic3VjY2VzcyI7czoxODoiTW9uaXRvcmluZyBzdG9wcGVkIjt9', 1797149637),
('QrGVDZdbEOY7q67QoNVIsyOmWF1uJkJH0IOp2l4V', 1, '127.0.0.1', '', 'YTo0OntzOjY6Il90b2tlbiI7czo0MDoiOXRRamVkRWtwQUU0OUpzNTZBaTlpVW5TbENLZVAzY0kwaDRNQ05uVSI7czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6NzE6Imh0dHA6Ly8xMjcuMC4wLjE6ODAwMC9saXZlLzFlZmIxMjFjLTkxOWMtNDZjNC04NWVmLTQxZDc0M2QwYjA2Yy9wcmV2aWV3IjtzOjU6InJvdXRlIjtzOjEyOiJsaXZlLnByZXZpZXciO31zOjY6Il9mbGFzaCI7YToyOntzOjM6Im9sZCI7YTowOnt9czozOiJuZXciO2E6MDp7fX1zOjUwOiJsb2dpbl93ZWJfNTliYTM2YWRkYzJiMmY5NDAxNTgwZjAxNGM3ZjU4ZWE0ZTMwOTg5ZCI7aToxO30=', 1797143189),
('s4vZCbvfl984ucHiM4Uv5mspYIG2fLuHwPlSg71a', 1, '127.0.0.1', 'Python-urllib/3.14', 'YTo0OntzOjY6Il90b2tlbiI7czo0MDoiUUZraXZOOVMzWGgyZkVlMm0wek5pTkx5SUg1MHZ1eXNGV1VzUVNXeiI7czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6MzU6Imh0dHA6Ly8xMjcuMC4wLjE6ODAwMC9hbmFseXNpcy1qb2JzIjtzOjU6InJvdXRlIjtzOjE5OiJhbmFseXNpcy1qb2JzLmluZGV4Ijt9czo2OiJfZmxhc2giO2E6Mjp7czozOiJvbGQiO2E6MDp7fXM6MzoibmV3IjthOjA6e319czo1MDoibG9naW5fd2ViXzU5YmEzNmFkZGMyYjJmOTQwMTU4MGYwMTRjN2Y1OGVhNGUzMDk4OWQiO2k6MTt9', 1797140477),
('sj3OcwWg4VYDSb5KwDSC1ZPIrdPFANxjb8dd7DH0', 1, '127.0.0.1', 'Python-urllib/3.14', 'YTo0OntzOjY6Il90b2tlbiI7czo0MDoiV2s5cnV1eFNNUno0eGRhWnBXSXh3STJ5Vldzclc5SkdsWHVBVG5haiI7czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6Mjk6Imh0dHA6Ly8xMjcuMC4wLjE6ODAwMC9yZXBvcnRzIjtzOjU6InJvdXRlIjtzOjEzOiJyZXBvcnRzLmluZGV4Ijt9czo2OiJfZmxhc2giO2E6Mjp7czozOiJvbGQiO2E6MDp7fXM6MzoibmV3IjthOjA6e319czo1MDoibG9naW5fd2ViXzU5YmEzNmFkZGMyYjJmOTQwMTU4MGYwMTRjN2Y1OGVhNGUzMDk4OWQiO2k6MTt9', 1797139673),
('ThHlb2QnOFFSF8ueMeFGJ5dccvxGRV4qZQ5Xb3zY', NULL, '127.0.0.1', 'Python-urllib/3.14', 'YTozOntzOjY6Il90b2tlbiI7czo0MDoiNFk5TmpMdVZEVldveHd0a2J0N2xFblI0NTN5RGRUcE05bGRTTk1GbyI7czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6Mjc6Imh0dHA6Ly8xMjcuMC4wLjE6ODAwMC9sb2dpbiI7czo1OiJyb3V0ZSI7czo1OiJsb2dpbiI7fXM6NjoiX2ZsYXNoIjthOjI6e3M6Mzoib2xkIjthOjA6e31zOjM6Im5ldyI7YTowOnt9fX0=', 1797140412),
('TQuQsPIfdme4GeReAzXYumynss3YO2Nft51p0ksG', 1, '127.0.0.1', 'curl/8.23.0', 'YTo0OntzOjY6Il90b2tlbiI7czo0MDoic0ZhZzN4TTUyV2hHRno0VjdoYXZiZXdIS3pYVWhSU0dJM2hEZTd5VCI7czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6NzI6Imh0dHA6Ly8xMjcuMC4wLjEvYWlfY2xhc3Nyb29tX2NoZWF0X2RldGVjdGlvbi9kYXNoYm9hcmQvcHVibGljL2Rhc2hib2FyZCI7czo1OiJyb3V0ZSI7czo5OiJkYXNoYm9hcmQiO31zOjY6Il9mbGFzaCI7YToyOntzOjM6Im9sZCI7YTowOnt9czozOiJuZXciO2E6MDp7fX1zOjUwOiJsb2dpbl93ZWJfNTliYTM2YWRkYzJiMmY5NDAxNTgwZjAxNGM3ZjU4ZWE0ZTMwOTg5ZCI7aToxO30=', 1797143699),
('uMucSPzFS3vo0WOAjdj0PY5oip8WQjCZDmAwmPHX', 1, '127.0.0.1', 'python-requests/2.34.2', 'YTo0OntzOjY6Il90b2tlbiI7czo0MDoiempLTUJzUHBKTFpXNENNNndLYUtGbERva3d3WU9HSG15T3AyRE1NTCI7czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6MjY6Imh0dHA6Ly8xMjcuMC4wLjE6ODAwMC9saXZlIjtzOjU6InJvdXRlIjtzOjEwOiJsaXZlLmluZGV4Ijt9czo2OiJfZmxhc2giO2E6Mjp7czozOiJvbGQiO2E6MDp7fXM6MzoibmV3IjthOjA6e319czo1MDoibG9naW5fd2ViXzU5YmEzNmFkZGMyYjJmOTQwMTU4MGYwMTRjN2Y1OGVhNGUzMDk4OWQiO2k6MTt9', 1797154517),
('VB5HRNFZpbgWsRizev7lueIprHpPxjeLARC0UvT4', 1, '127.0.0.1', 'Python-urllib/3.14', 'YTo0OntzOjY6Il90b2tlbiI7czo0MDoiNXZpRm5KQlRxNktUSHZBUXBNR1p3UjRxNWlLVnlqUWlUVldwMjE5SSI7czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6MjY6Imh0dHA6Ly8xMjcuMC4wLjE6ODAwMC9saXZlIjtzOjU6InJvdXRlIjtzOjEwOiJsaXZlLmluZGV4Ijt9czo2OiJfZmxhc2giO2E6Mjp7czozOiJvbGQiO2E6MDp7fXM6MzoibmV3IjthOjA6e319czo1MDoibG9naW5fd2ViXzU5YmEzNmFkZGMyYjJmOTQwMTU4MGYwMTRjN2Y1OGVhNGUzMDk4OWQiO2k6MTt9', 1797139385),
('VlhJjgYAbkr5cPQNIs3FRdJi3bTGswrs3LkICIcs', 1, '127.0.0.1', 'curl/8.23.0', 'YTo0OntzOjY6Il90b2tlbiI7czo0MDoianZucFNGa2ZycEdqc0VueExPSmIzQnZDeXN5N0NxVU5HY25VN09PMiI7czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6MTEwOiJodHRwOi8vMTI3LjAuMC4xL2FpX2NsYXNzcm9vbV9jaGVhdF9kZXRlY3Rpb24vZGFzaGJvYXJkL3B1YmxpYy9saXZlLzgxNTEzZDAzLWE2OTUtNDFkZi1iM2I2LWUwNjdmNTJkMTRlZS9mcmFtZSI7czo1OiJyb3V0ZSI7czoxMDoibGl2ZS5mcmFtZSI7fXM6NjoiX2ZsYXNoIjthOjI6e3M6Mzoib2xkIjthOjA6e31zOjM6Im5ldyI7YTowOnt9fXM6NTA6ImxvZ2luX3dlYl81OWJhMzZhZGRjMmIyZjk0MDE1ODBmMDE0YzdmNThlYTRlMzA5ODlkIjtpOjE7fQ==', 1797144249),
('WTNtdMJt45eJScILKQ37TSVXe1vMOHs8agcz5EhQ', 1, '127.0.0.1', 'curl/8.23.0', 'YTo0OntzOjY6Il90b2tlbiI7czo0MDoid0J2QVFTUlE5VTdQclJjU2xrZzZicThlN0JFZDhiWmtmT0plVmdBaSI7czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6MTEwOiJodHRwOi8vMTI3LjAuMC4xL2FpX2NsYXNzcm9vbV9jaGVhdF9kZXRlY3Rpb24vZGFzaGJvYXJkL3B1YmxpYy9saXZlLzRlNmRhYjM0LWQ4ZjYtNDljNi04YmEyLTI2YjYxZjRiZTNhOS9mcmFtZSI7czo1OiJyb3V0ZSI7czoxMDoibGl2ZS5mcmFtZSI7fXM6NjoiX2ZsYXNoIjthOjI6e3M6Mzoib2xkIjthOjA6e31zOjM6Im5ldyI7YTowOnt9fXM6NTA6ImxvZ2luX3dlYl81OWJhMzZhZGRjMmIyZjk0MDE1ODBmMDE0YzdmNThlYTRlMzA5ODlkIjtpOjE7fQ==', 1797143923),
('XJFXQtgjnpqlsKORsK27H2xVZZKn2HHbrYNThYlg', NULL, '127.0.0.1', 'curl/8.23.0', 'YTozOntzOjY6Il90b2tlbiI7czo0MDoiVFV2cGFrdzI0OWZmVW90Z0JnU1JaczRCdUtJT2M0QXNVWnJuMncyMCI7czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6Njg6Imh0dHA6Ly8xMjcuMC4wLjEvYWlfY2xhc3Nyb29tX2NoZWF0X2RldGVjdGlvbi9kYXNoYm9hcmQvcHVibGljL2xvZ2luIjtzOjU6InJvdXRlIjtzOjU6ImxvZ2luIjt9czo2OiJfZmxhc2giO2E6Mjp7czozOiJvbGQiO2E6MDp7fXM6MzoibmV3IjthOjA6e319fQ==', 1797143018),
('yoX1vgmmDoJe9x8eitoawG5KUiPGo8EYksyKbpUc', 1, '127.0.0.1', 'Python-urllib/3.14', 'YTo0OntzOjY6Il90b2tlbiI7czo0MDoiYjhCM1V6Y0tETUZxaGM1THZ6ZnZNYWNleTROcXo5MjZ3VEM2aVFQdyI7czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6MzE6Imh0dHA6Ly8xMjcuMC4wLjE6ODAwMC9kYXNoYm9hcmQiO3M6NToicm91dGUiO3M6OToiZGFzaGJvYXJkIjt9czo2OiJfZmxhc2giO2E6Mjp7czozOiJvbGQiO2E6MDp7fXM6MzoibmV3IjthOjA6e319czo1MDoibG9naW5fd2ViXzU5YmEzNmFkZGMyYjJmOTQwMTU4MGYwMTRjN2Y1OGVhNGUzMDk4OWQiO2k6MTt9', 1797140490),
('Z52S75HJaVfTa67Gur4ObxWjYdDgnFHYOAaWouVS', 1, '127.0.0.1', 'python-requests/2.34.2', 'YTo0OntzOjY6Il90b2tlbiI7czo0MDoiTERnNDdIZzJtWExKOTA3cThzNWY2RXBYT0FqdmNZd2JrV3Jadzg0RCI7czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6MjY6Imh0dHA6Ly8xMjcuMC4wLjE6ODAwMC9saXZlIjtzOjU6InJvdXRlIjtzOjEwOiJsaXZlLmluZGV4Ijt9czo2OiJfZmxhc2giO2E6Mjp7czozOiJvbGQiO2E6MDp7fXM6MzoibmV3IjthOjA6e319czo1MDoibG9naW5fd2ViXzU5YmEzNmFkZGMyYjJmOTQwMTU4MGYwMTRjN2Y1OGVhNGUzMDk4OWQiO2k6MTt9', 1797152367),
('ZYh5PXGBFrIOg49riMb2Anq6ZBvF5LQp7ZJLnxRU', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT; Windows NT 10.0; en-US) WindowsPowerShell/5.1.26100.10248', 'YTozOntzOjY6Il90b2tlbiI7czo0MDoieG1pOUZKTFpVSVBxSUhUaW1kZHd4Nk5ndjIzMTliZ29ETngyZDhPeiI7czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6MjE6Imh0dHA6Ly8xMjcuMC4wLjE6ODAwMCI7czo1OiJyb3V0ZSI7Tjt9czo2OiJfZmxhc2giO2E6Mjp7czozOiJvbGQiO2E6MDp7fXM6MzoibmV3IjthOjA6e319fQ==', 1797152453);

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `remember_token` varchar(100) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `name`, `email`, `email_verified_at`, `password`, `remember_token`, `created_at`, `updated_at`, `deleted_at`) VALUES
(1, 'System Admin', 'admin@example.com', '2026-09-06 03:44:07', '$2y$12$tLVANEz05T//GnvnT9AVpuc8RnAsaqHBj1F6mi9xLOmRW8SKIW7O.', 'zc2bAPpeKnSYXqJEuXw2QnA5VS5b68iuXZUnhxG8QBKWT2G5cpa8JWga7xkN', '2026-09-06 03:44:07', '2026-12-09 22:28:33', NULL),
(2, 'Exam Admin', 'examadmin@example.com', '2026-09-06 03:44:07', '$2y$12$g09uwuwVaDZs6QRYYqI9vOaO.9.E5uDloZUkOQenUOB0urJhdP3MK', NULL, '2026-09-06 03:44:07', '2026-09-06 03:44:07', NULL),
(3, 'Exam Admin (legacy)', 'exam@example.com', '2026-09-06 03:44:08', '$2y$12$AjpqC6mUKoWJcYwqc1PmGOFkQQlE8TXzgJGNx6vcacHqFMdU2qN6G', NULL, '2026-09-06 03:44:08', '2026-09-06 03:44:08', NULL),
(4, 'Invigilator', 'invigilator@example.com', '2026-09-06 03:44:08', '$2y$12$4NSZrV3go1nRLfm1QztKyeXdn/QYqXSIjg3sHKPzXpoC9.QAquhQW', NULL, '2026-09-06 03:44:08', '2026-09-06 03:44:08', NULL),
(5, 'Reviewer', 'reviewer@example.com', '2026-09-06 03:44:08', '$2y$12$sfoMLbgqHAulh83s7DLyDOIyjHt79MmCiZy3PjaM2jWAu/zXhcycK', NULL, '2026-09-06 03:44:08', '2026-09-06 03:44:08', NULL),
(6, 'Auditor', 'auditor@example.com', '2026-09-06 03:44:08', '$2y$12$WdaaPf2z/RteQgSHJfxabewyzROSoFY6nAgTeyOSxH/JgTvNz7iDC', NULL, '2026-09-06 03:44:08', '2026-09-06 03:44:08', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `video_assets`
--

CREATE TABLE `video_assets` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `exam_session_id` bigint(20) UNSIGNED NOT NULL,
  `original_filename` varchar(255) NOT NULL,
  `stored_filename` varchar(255) NOT NULL,
  `mime_type` varchar(100) NOT NULL,
  `size_bytes` bigint(20) NOT NULL,
  `duration_seconds` double DEFAULT NULL,
  `width` int(11) DEFAULT NULL,
  `height` int(11) DEFAULT NULL,
  `fps` double DEFAULT NULL,
  `codec` varchar(50) DEFAULT NULL,
  `checksum_sha256` varchar(64) DEFAULT NULL,
  `validation_status` enum('pending','valid','invalid') NOT NULL DEFAULT 'pending',
  `validation_error` text DEFAULT NULL,
  `uploaded_by` bigint(20) UNSIGNED NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `video_assets`
--

INSERT INTO `video_assets` (`id`, `exam_session_id`, `original_filename`, `stored_filename`, `mime_type`, `size_bytes`, `duration_seconds`, `width`, `height`, `fps`, `codec`, `checksum_sha256`, `validation_status`, `validation_error`, `uploaded_by`, `created_at`, `updated_at`, `deleted_at`) VALUES
(4, 1, 'student-exam.mp4', '7b8386fb-9b01-4af4-bb18-34dd66e1cbda.mp4', 'video/mp4', 7513736, NULL, NULL, NULL, NULL, NULL, '0806f1cf79f6f3207eeb9d88ee308fd6511382dac9ba2d6fdb850a8ed9895868', 'valid', NULL, 1, '2026-12-08 22:35:15', '2026-12-13 03:35:46', NULL),
(5, 1, 'student-exam.mp4', 'e6483acd-712c-4050-b4f5-158b3f363382.mp4', 'video/mp4', 7513736, NULL, NULL, NULL, NULL, NULL, '0806f1cf79f6f3207eeb9d88ee308fd6511382dac9ba2d6fdb850a8ed9895868', 'valid', NULL, 1, '2026-12-09 01:59:00', '2026-12-13 03:35:44', NULL),
(6, 1, 'classroom-e2e-test.mp4', 'ca513b19-2a1c-4616-a051-a763467d214c.mp4', 'video/mp4', 1249873, NULL, NULL, NULL, NULL, NULL, '2e210682543dbd64ae20a23740de265015639d1c0d654d509c7af3f110456e75', 'valid', NULL, 1, '2026-12-09 21:38:06', '2026-12-13 03:35:41', NULL),
(7, 1, 'student-exam.mp4', 'da947ae2-1b75-4a19-a7ea-fde8a480f8cf.mp4', 'video/mp4', 7513736, NULL, NULL, NULL, NULL, NULL, '0806f1cf79f6f3207eeb9d88ee308fd6511382dac9ba2d6fdb850a8ed9895868', 'valid', NULL, 1, '2026-12-12 21:30:55', '2026-12-13 03:35:43', NULL);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `analysis_jobs`
--
ALTER TABLE `analysis_jobs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `analysis_jobs_video_asset_id_foreign` (`video_asset_id`),
  ADD KEY `analysis_jobs_camera_source_id_foreign` (`camera_source_id`),
  ADD KEY `analysis_jobs_model_version_id_foreign` (`model_version_id`),
  ADD KEY `analysis_jobs_created_by_foreign` (`created_by`),
  ADD KEY `analysis_jobs_exam_session_id_status_index` (`exam_session_id`,`status`),
  ADD KEY `analysis_jobs_remote_job_id_index` (`remote_job_id`),
  ADD KEY `analysis_jobs_submission_status_index` (`submission_status`);

--
-- Indexes for table `audit_logs`
--
ALTER TABLE `audit_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `audit_logs_actor_id_action_index` (`actor_id`,`action`),
  ADD KEY `audit_logs_target_type_target_id_index` (`target_type`,`target_id`);

--
-- Indexes for table `cache`
--
ALTER TABLE `cache`
  ADD PRIMARY KEY (`key`),
  ADD KEY `cache_expiration_index` (`expiration`);

--
-- Indexes for table `cache_locks`
--
ALTER TABLE `cache_locks`
  ADD PRIMARY KEY (`key`),
  ADD KEY `cache_locks_expiration_index` (`expiration`);

--
-- Indexes for table `camera_sources`
--
ALTER TABLE `camera_sources`
  ADD PRIMARY KEY (`id`),
  ADD KEY `camera_sources_created_by_foreign` (`created_by`),
  ADD KEY `camera_sources_exam_session_id_source_type_index` (`exam_session_id`,`source_type`);

--
-- Indexes for table `detection_events`
--
ALTER TABLE `detection_events`
  ADD PRIMARY KEY (`id`),
  ADD KEY `detection_events_model_version_id_foreign` (`model_version_id`),
  ADD KEY `detection_events_reviewed_by_foreign` (`reviewed_by`),
  ADD KEY `detection_events_exam_session_id_event_type_index` (`exam_session_id`,`event_type`),
  ADD KEY `detection_events_analysis_job_id_review_status_index` (`analysis_job_id`,`review_status`),
  ADD KEY `detection_events_incident_group_id_index` (`incident_group_id`),
  ADD KEY `detection_events_analysis_job_id_review_priority_index` (`analysis_job_id`,`review_priority`),
  ADD KEY `detection_events_analysis_job_id_remote_event_id_index` (`analysis_job_id`,`remote_event_id`);

--
-- Indexes for table `event_evidence`
--
ALTER TABLE `event_evidence`
  ADD PRIMARY KEY (`id`),
  ADD KEY `event_evidence_detection_event_id_foreign` (`detection_event_id`);

--
-- Indexes for table `exam_rooms`
--
ALTER TABLE `exam_rooms`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `exam_rooms_name_unique` (`name`),
  ADD KEY `exam_rooms_name_index` (`name`);

--
-- Indexes for table `exam_sessions`
--
ALTER TABLE `exam_sessions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `exam_sessions_created_by_foreign` (`created_by`),
  ADD KEY `exam_sessions_exam_room_id_status_index` (`exam_room_id`,`status`);

--
-- Indexes for table `failed_jobs`
--
ALTER TABLE `failed_jobs`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`);

--
-- Indexes for table `incident_groups`
--
ALTER TABLE `incident_groups`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `incident_groups_grouping_key_unique` (`grouping_key`),
  ADD KEY `incident_groups_best_evidence_id_foreign` (`best_evidence_id`),
  ADD KEY `incident_groups_analysis_job_id_review_priority_index` (`analysis_job_id`,`review_priority`),
  ADD KEY `incident_groups_analysis_job_id_event_type_index` (`analysis_job_id`,`event_type`),
  ADD KEY `incident_groups_exam_session_id_event_type_index` (`exam_session_id`,`event_type`);

--
-- Indexes for table `jobs`
--
ALTER TABLE `jobs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `jobs_queue_index` (`queue`);

--
-- Indexes for table `job_batches`
--
ALTER TABLE `job_batches`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `login_security_events`
--
ALTER TABLE `login_security_events`
  ADD PRIMARY KEY (`id`),
  ADD KEY `login_security_events_unblocked_by_foreign` (`unblocked_by`),
  ADD KEY `login_security_events_normalized_email_normalized_ip_index` (`normalized_email`,`normalized_ip`),
  ADD KEY `login_security_events_blocked_until_index` (`blocked_until`),
  ADD KEY `login_security_events_normalized_email_index` (`normalized_email`),
  ADD KEY `login_security_events_normalized_ip_index` (`normalized_ip`);

--
-- Indexes for table `migrations`
--
ALTER TABLE `migrations`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `model_versions`
--
ALTER TABLE `model_versions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `model_versions_name_version_unique` (`name`,`version`),
  ADD UNIQUE KEY `model_versions_checksum_sha256_unique` (`checksum_sha256`);

--
-- Indexes for table `password_reset_tokens`
--
ALTER TABLE `password_reset_tokens`
  ADD PRIMARY KEY (`email`);

--
-- Indexes for table `permissions`
--
ALTER TABLE `permissions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `permissions_name_unique` (`name`);

--
-- Indexes for table `permission_role`
--
ALTER TABLE `permission_role`
  ADD PRIMARY KEY (`role_id`,`permission_id`),
  ADD KEY `permission_role_permission_id_foreign` (`permission_id`);

--
-- Indexes for table `processing_metrics`
--
ALTER TABLE `processing_metrics`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `processing_metrics_analysis_job_id_unique` (`analysis_job_id`);

--
-- Indexes for table `retention_actions`
--
ALTER TABLE `retention_actions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `retention_actions_actor_id_foreign` (`actor_id`);

--
-- Indexes for table `review_decisions`
--
ALTER TABLE `review_decisions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `review_decisions_detection_event_id_foreign` (`detection_event_id`),
  ADD KEY `review_decisions_exam_session_id_foreign` (`exam_session_id`),
  ADD KEY `review_decisions_reviewed_by_foreign` (`reviewed_by`);

--
-- Indexes for table `roles`
--
ALTER TABLE `roles`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `roles_name_unique` (`name`);

--
-- Indexes for table `role_user`
--
ALTER TABLE `role_user`
  ADD PRIMARY KEY (`role_id`,`user_id`),
  ADD KEY `role_user_user_id_foreign` (`user_id`);

--
-- Indexes for table `sessions`
--
ALTER TABLE `sessions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `sessions_user_id_index` (`user_id`),
  ADD KEY `sessions_last_activity_index` (`last_activity`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `users_email_unique` (`email`);

--
-- Indexes for table `video_assets`
--
ALTER TABLE `video_assets`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `video_assets_stored_filename_unique` (`stored_filename`),
  ADD KEY `video_assets_uploaded_by_foreign` (`uploaded_by`),
  ADD KEY `video_assets_exam_session_id_validation_status_index` (`exam_session_id`,`validation_status`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `analysis_jobs`
--
ALTER TABLE `analysis_jobs`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=35;

--
-- AUTO_INCREMENT for table `audit_logs`
--
ALTER TABLE `audit_logs`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2336;

--
-- AUTO_INCREMENT for table `camera_sources`
--
ALTER TABLE `camera_sources`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `detection_events`
--
ALTER TABLE `detection_events`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=935;

--
-- AUTO_INCREMENT for table `event_evidence`
--
ALTER TABLE `event_evidence`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=956;

--
-- AUTO_INCREMENT for table `exam_rooms`
--
ALTER TABLE `exam_rooms`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `exam_sessions`
--
ALTER TABLE `exam_sessions`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `failed_jobs`
--
ALTER TABLE `failed_jobs`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `incident_groups`
--
ALTER TABLE `incident_groups`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=43;

--
-- AUTO_INCREMENT for table `jobs`
--
ALTER TABLE `jobs`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=24;

--
-- AUTO_INCREMENT for table `login_security_events`
--
ALTER TABLE `login_security_events`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `migrations`
--
ALTER TABLE `migrations`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=20;

--
-- AUTO_INCREMENT for table `model_versions`
--
ALTER TABLE `model_versions`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `permissions`
--
ALTER TABLE `permissions`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT for table `processing_metrics`
--
ALTER TABLE `processing_metrics`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=26;

--
-- AUTO_INCREMENT for table `retention_actions`
--
ALTER TABLE `retention_actions`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `review_decisions`
--
ALTER TABLE `review_decisions`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `roles`
--
ALTER TABLE `roles`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `video_assets`
--
ALTER TABLE `video_assets`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `analysis_jobs`
--
ALTER TABLE `analysis_jobs`
  ADD CONSTRAINT `analysis_jobs_camera_source_id_foreign` FOREIGN KEY (`camera_source_id`) REFERENCES `camera_sources` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `analysis_jobs_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `analysis_jobs_exam_session_id_foreign` FOREIGN KEY (`exam_session_id`) REFERENCES `exam_sessions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `analysis_jobs_model_version_id_foreign` FOREIGN KEY (`model_version_id`) REFERENCES `model_versions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `analysis_jobs_video_asset_id_foreign` FOREIGN KEY (`video_asset_id`) REFERENCES `video_assets` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `audit_logs`
--
ALTER TABLE `audit_logs`
  ADD CONSTRAINT `audit_logs_actor_id_foreign` FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `camera_sources`
--
ALTER TABLE `camera_sources`
  ADD CONSTRAINT `camera_sources_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `camera_sources_exam_session_id_foreign` FOREIGN KEY (`exam_session_id`) REFERENCES `exam_sessions` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `detection_events`
--
ALTER TABLE `detection_events`
  ADD CONSTRAINT `detection_events_analysis_job_id_foreign` FOREIGN KEY (`analysis_job_id`) REFERENCES `analysis_jobs` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `detection_events_exam_session_id_foreign` FOREIGN KEY (`exam_session_id`) REFERENCES `exam_sessions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `detection_events_incident_group_id_foreign` FOREIGN KEY (`incident_group_id`) REFERENCES `incident_groups` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `detection_events_model_version_id_foreign` FOREIGN KEY (`model_version_id`) REFERENCES `model_versions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `detection_events_reviewed_by_foreign` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `event_evidence`
--
ALTER TABLE `event_evidence`
  ADD CONSTRAINT `event_evidence_detection_event_id_foreign` FOREIGN KEY (`detection_event_id`) REFERENCES `detection_events` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `exam_sessions`
--
ALTER TABLE `exam_sessions`
  ADD CONSTRAINT `exam_sessions_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `exam_sessions_exam_room_id_foreign` FOREIGN KEY (`exam_room_id`) REFERENCES `exam_rooms` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `incident_groups`
--
ALTER TABLE `incident_groups`
  ADD CONSTRAINT `incident_groups_analysis_job_id_foreign` FOREIGN KEY (`analysis_job_id`) REFERENCES `analysis_jobs` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `incident_groups_best_evidence_id_foreign` FOREIGN KEY (`best_evidence_id`) REFERENCES `event_evidence` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `incident_groups_exam_session_id_foreign` FOREIGN KEY (`exam_session_id`) REFERENCES `exam_sessions` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `login_security_events`
--
ALTER TABLE `login_security_events`
  ADD CONSTRAINT `login_security_events_unblocked_by_foreign` FOREIGN KEY (`unblocked_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `permission_role`
--
ALTER TABLE `permission_role`
  ADD CONSTRAINT `permission_role_permission_id_foreign` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `permission_role_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `processing_metrics`
--
ALTER TABLE `processing_metrics`
  ADD CONSTRAINT `processing_metrics_analysis_job_id_foreign` FOREIGN KEY (`analysis_job_id`) REFERENCES `analysis_jobs` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `retention_actions`
--
ALTER TABLE `retention_actions`
  ADD CONSTRAINT `retention_actions_actor_id_foreign` FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `review_decisions`
--
ALTER TABLE `review_decisions`
  ADD CONSTRAINT `review_decisions_detection_event_id_foreign` FOREIGN KEY (`detection_event_id`) REFERENCES `detection_events` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `review_decisions_exam_session_id_foreign` FOREIGN KEY (`exam_session_id`) REFERENCES `exam_sessions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `review_decisions_reviewed_by_foreign` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `role_user`
--
ALTER TABLE `role_user`
  ADD CONSTRAINT `role_user_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `role_user_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `video_assets`
--
ALTER TABLE `video_assets`
  ADD CONSTRAINT `video_assets_exam_session_id_foreign` FOREIGN KEY (`exam_session_id`) REFERENCES `exam_sessions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `video_assets_uploaded_by_foreign` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
