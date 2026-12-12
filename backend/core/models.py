from django.contrib.auth.models import AbstractBaseUser, BaseUserManager, PermissionsMixin
from django.db import models
from django.utils import timezone


class UserManager(BaseUserManager):
    def create_user(self, email, name, password=None, role='student', **extra_fields):
        if not email:
            raise ValueError('Email is required')
        email = self.normalize_email(email)
        user = self.model(email=email, name=name, role=role, **extra_fields)
        user.set_password(password)
        user.save(using=self._db)
        return user

    def create_superuser(self, email, name, password=None, **extra_fields):
        extra_fields.setdefault('is_staff', True)
        extra_fields.setdefault('is_superuser', True)
        return self.create_user(email, name, password, role='mentor', **extra_fields)


class User(AbstractBaseUser, PermissionsMixin):
    ROLE_CHOICES = [('student', 'Student'), ('mentor', 'Mentor')]

    name = models.CharField(max_length=100)
    email = models.EmailField(max_length=150, unique=True)
    role = models.CharField(max_length=20, choices=ROLE_CHOICES, default='student')
    join_date = models.DateField(default=timezone.localdate)
    is_active = models.BooleanField(default=True)
    is_staff = models.BooleanField(default=False)

    objects = UserManager()

    USERNAME_FIELD = 'email'
    REQUIRED_FIELDS = ['name']

    def __str__(self):
        return f"{self.name} ({self.role})"


class Platform(models.Model):
    platform_name = models.CharField(max_length=50, unique=True)
    base_url = models.URLField(max_length=255)

    def __str__(self):
        return self.platform_name


class Problem(models.Model):
    platform = models.ForeignKey(Platform, on_delete=models.CASCADE, related_name='problems')
    problem_code = models.CharField(max_length=100)
    title = models.CharField(max_length=255)
    difficulty_level = models.CharField(max_length=50, default='Easy')
    topic = models.CharField(max_length=255, blank=True, null=True)

    class Meta:
        unique_together = ('platform', 'problem_code')

    def __str__(self):
        return f"{self.platform.platform_name}: {self.problem_code}"


class UserPlatformProfile(models.Model):
    user = models.ForeignKey(User, on_delete=models.CASCADE, related_name='platform_profiles')
    platform = models.ForeignKey(Platform, on_delete=models.CASCADE, related_name='user_profiles')
    handle = models.CharField(max_length=100)
    rank_title = models.CharField(max_length=100, blank=True, null=True)
    current_rating = models.IntegerField(blank=True, null=True)
    max_rating = models.IntegerField(blank=True, null=True)
    problems_solved = models.IntegerField(default=0)
    last_sync_date = models.DateTimeField(blank=True, null=True)

    class Meta:
        unique_together = ('user', 'platform')

    def __str__(self):
        return f"{self.user.name} - {self.platform.platform_name} ({self.handle})"


class Contest(models.Model):
    platform = models.ForeignKey(Platform, on_delete=models.CASCADE, related_name='contests')
    name = models.CharField(max_length=255)
    start_time = models.DateTimeField(blank=True, null=True)

    def __str__(self):
        return f"{self.platform.platform_name}: {self.name}"


class ContestPerformance(models.Model):
    profile = models.ForeignKey(UserPlatformProfile, on_delete=models.CASCADE, related_name='contest_performances')
    contest = models.ForeignKey(Contest, on_delete=models.CASCADE, related_name='performances')
    contest_rank = models.IntegerField(blank=True, null=True)
    rating_change = models.IntegerField(blank=True, null=True)
    new_rating = models.IntegerField(blank=True, null=True)

    class Meta:
        unique_together = ('profile', 'contest')


class UserSolvedProblem(models.Model):
    user = models.ForeignKey(User, on_delete=models.CASCADE, related_name='solved_problems')
    platform = models.ForeignKey(Platform, on_delete=models.CASCADE, related_name='solved_by_users')
    problem_code = models.CharField(max_length=100)
    title = models.CharField(max_length=255, blank=True, null=True)
    difficulty_level = models.CharField(max_length=50, blank=True, null=True)
    topic = models.CharField(max_length=255, blank=True, null=True)
    solved_at = models.DateTimeField(default=timezone.now)

    class Meta:
        unique_together = ('user', 'platform', 'problem_code')


class AggregatedStats(models.Model):
    user = models.OneToOneField(User, on_delete=models.CASCADE, related_name='aggregated_stats')
    total_problems_solved = models.IntegerField(default=0)
    total_contests = models.IntegerField(default=0)
    highest_platform = models.ForeignKey(Platform, on_delete=models.SET_NULL, blank=True, null=True)
    consistency_score = models.DecimalField(max_digits=6, decimal_places=2, default=0.00)
    problem_solving_score = models.DecimalField(max_digits=6, decimal_places=2, default=0.00)
    composite_score = models.DecimalField(max_digits=6, decimal_places=2, blank=True, null=True)
    last_updated = models.DateTimeField(auto_now=True)


class MentorStudentAssignment(models.Model):
    STATUS_CHOICES = [('pending', 'Pending'), ('accepted', 'Accepted'), ('rejected', 'Rejected')]

    mentor = models.ForeignKey(User, on_delete=models.CASCADE, related_name='mentoring_assignments')
    student = models.ForeignKey(User, on_delete=models.CASCADE, related_name='student_assignments')
    status = models.CharField(max_length=20, choices=STATUS_CHOICES, default='pending')
    invited_at = models.DateTimeField(auto_now_add=True)
    responded_at = models.DateTimeField(blank=True, null=True)

    class Meta:
        unique_together = ('mentor', 'student')


class MentorNote(models.Model):
    mentor = models.ForeignKey(User, on_delete=models.CASCADE, related_name='written_notes')
    student = models.ForeignKey(User, on_delete=models.CASCADE, related_name='received_notes')
    note_text = models.TextField()
    created_at = models.DateTimeField(auto_now_add=True)


class MentorGoal(models.Model):
    STATUS_CHOICES = [('pending', 'Pending'), ('completed', 'Completed')]

    mentor = models.ForeignKey(User, on_delete=models.CASCADE, related_name='assigned_goals')
    student = models.ForeignKey(User, on_delete=models.CASCADE, related_name='student_goals')
    goal_title = models.CharField(max_length=255)
    target_problems = models.IntegerField(blank=True, null=True)
    target_rating = models.IntegerField(blank=True, null=True)
    target_date = models.DateField(blank=True, null=True)
    status = models.CharField(max_length=20, choices=STATUS_CHOICES, default='pending')
    created_at = models.DateTimeField(auto_now_add=True)


class AIConversation(models.Model):
    user = models.ForeignKey(User, on_delete=models.CASCADE, related_name='ai_conversations')
    title = models.CharField(max_length=255, default='New Conversation')
    created_at = models.DateTimeField(auto_now_add=True)
    updated_at = models.DateTimeField(auto_now=True)


class AIMessage(models.Model):
    ROLE_CHOICES = [('user', 'User'), ('assistant', 'Assistant'), ('system', 'System')]

    conversation = models.ForeignKey(AIConversation, on_delete=models.CASCADE, related_name='messages')
    role = models.CharField(max_length=20, choices=ROLE_CHOICES)
    content = models.TextField()
    metadata = models.JSONField(blank=True, null=True)
    created_at = models.DateTimeField(auto_now_add=True)


class AIPracticePlan(models.Model):
    STATUS_CHOICES = [('active', 'Active'), ('completed', 'Completed'), ('archived', 'Archived')]

    user = models.ForeignKey(User, on_delete=models.CASCADE, related_name='practice_plans')
    conversation = models.ForeignKey(AIConversation, on_delete=models.SET_NULL, blank=True, null=True)
    title = models.CharField(max_length=255)
    duration_days = models.IntegerField(default=7)
    objective = models.TextField(blank=True, null=True)
    status = models.CharField(max_length=20, choices=STATUS_CHOICES, default='active')
    created_at = models.DateTimeField(auto_now_add=True)


class AIPlanTask(models.Model):
    plan = models.ForeignKey(AIPracticePlan, on_delete=models.CASCADE, related_name='tasks')
    day_number = models.IntegerField(default=1)
    topic = models.CharField(max_length=100, blank=True, null=True)
    task_description = models.TextField()
    is_completed = models.BooleanField(default=False)
    completed_at = models.DateTimeField(blank=True, null=True)


class AIFeedback(models.Model):
    RATING_CHOICES = [('up', 'Up'), ('down', 'Down')]

    message = models.ForeignKey(AIMessage, on_delete=models.CASCADE, related_name='feedbacks')
    user = models.ForeignKey(User, on_delete=models.CASCADE, related_name='ai_feedbacks')
    rating = models.CharField(max_length=10, choices=RATING_CHOICES)
    created_at = models.DateTimeField(auto_now_add=True)
