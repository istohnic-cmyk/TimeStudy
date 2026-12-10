-- Apply once after upgrade_v3.sql. Back up the database first.
CREATE INDEX idx_attempt_user_question ON quiz_attempts(user_id,question_id,id);
CREATE INDEX idx_feedback_user_date ON feedback(user_id,created_at);
CREATE INDEX idx_schedule_task_day ON schedule_blocks(task_id,user_id,day,end_minute);
CREATE INDEX idx_audit_user_date ON audit_log(user_id,created_at);
