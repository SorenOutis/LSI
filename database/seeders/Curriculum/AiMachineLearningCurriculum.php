<?php

namespace Database\Seeders\Curriculum;

class AiMachineLearningCurriculum extends CourseCurriculum
{
    public function course(): array
    {
        return [
            'name' => 'AI & Machine Learning Foundations',
            'description' => 'Learn how machine learning systems are framed, trained, evaluated, and operated: data, regression, classification, ensembles, neural networks, LLMs, RAG, MLOps, and responsible AI.',
            'module_title' => 'Machine Learning Foundations',
            'module_description' => 'Twelve lessons from problem framing and data quality through supervised learning, neural networks, transformers, retrieval, MLOps, governance, and multimodal AI.',
            'learner_badge_name' => 'AI & Machine Learning Associate',
            'learner_badge_description' => 'Completed all 12 lessons in AI & Machine Learning Foundations.',
        ];
    }

    public function categories(): array
    {
        return [
            [
                'name' => 'ML Foundations',
                'slug' => 'ml-foundations',
                'description' => 'Problem framing, data, features, and evaluation design.',
                'sort_order' => 1,
            ],
            [
                'name' => 'Supervised Learning',
                'slug' => 'supervised-learning',
                'description' => 'Regression, classification, validation, trees, and ensembles.',
                'sort_order' => 2,
            ],
            [
                'name' => 'Neural Networks',
                'slug' => 'neural-networks',
                'description' => 'Deep learning, transformers, LLMs, retrieval, and multimodal models.',
                'sort_order' => 3,
            ],
            [
                'name' => 'AI in Production',
                'slug' => 'ai-production',
                'description' => 'MLOps, monitoring, responsible AI, and governance.',
                'sort_order' => 4,
            ],
        ];
    }

    public function topics(): array
    {
        return [
            $this->topic(
                slug: 'ml-problem-framing',
                title: 'ML Problem Framing',
                lessonTitle: 'Framing Machine Learning Problems and Baselines',
                description: 'Connect a real decision to a measurable prediction task.',
                subject: 'AI',
                category: 'ml-foundations',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'Start with the decision',
                introParagraph: 'A model is useful only if it changes a decision or action for the better. Framing defines the prediction target, the available data at decision time, and the cost of different errors.',
                imageSrc: '/images/lessons/ai-machine-learning/ml-problem-framing.svg',
                imageAlt: 'Diagram connecting a business decision, prediction target, data, and evaluation metric',
                imageCaption: 'The prediction task must be defined at the moment the decision is made.',
                sections: [
                    [
                        'heading' => 'From decision to target',
                        'body' => 'Describe the decision, who makes it, and what action follows. Define the prediction target so it is observable and available with the right timing. A label that is only known after the decision creates leakage. Consider whether a simpler rule or heuristic already solves the problem.',
                    ],
                    [
                        'heading' => 'Learning paradigms',
                        'body' => 'Supervised learning uses labelled examples for prediction. Unsupervised learning finds structure such as clusters or anomalies. Reinforcement learning optimises actions through reward. Semi-supervised and self-supervised methods use large unlabelled data. Choose the paradigm based on the feedback actually available.',
                    ],
                    [
                        'heading' => 'Baselines and success metrics',
                        'body' => 'Establish a trivial baseline such as the majority class or a simple heuristic. Define offline metrics and the business outcome they should move. Separate model quality from product value. A model that improves AUC but not the decision may add cost without benefit.',
                    ],
                ],
                callout: 'Start with the decision, not the model.',
                objectives: ['Translate a decision into a prediction task', 'Choose a learning paradigm from available feedback', 'Set baselines and success metrics'],
                takeaways: ['Labels must be available at prediction time.', 'A baseline prevents unnecessary complexity.', 'Offline metrics must connect to a real outcome.'],
                basicPairs: [
                    ['Why establish a simple baseline?', 'It sets a minimum bar and reveals whether machine learning adds value over existing rules.'],
                    ['What is label leakage?', 'Using information at training time that would not be available when making the real prediction.'],
                    ['When is unsupervised learning appropriate?', 'When labels are unavailable and the goal is structure, grouping, or anomaly detection.'],
                    ['Why separate model metrics from business outcomes?', 'A model can improve an offline score without improving the decision or user outcome.'],
                ],
                mcq: [
                    'front' => 'What should come first when framing an ML problem?',
                    'correct' => 'The decision the prediction will support',
                    'distractors' => ['The choice of neural network', 'The cloud provider'],
                    'explanation' => 'The decision determines the target, timing, data, and metric.',
                ],
                extraHtml: <<<'HTML'
<aside class="lesson-estimate" data-label="Estimate">
    <p>Size the first model before you build it.</p>
    <p>1,000 rows, 12 features, 1 target → a baseline model trains in seconds.<br>
    About 200 labelled examples are enough for the first evaluation.</p>
</aside>

<ol class="lesson-steps">
    <li>Name the decision and the person who makes it.</li>
    <li>Write the prediction target so it is known before the decision.</li>
    <li>Set a trivial baseline and one metric that maps to the outcome.</li>
    <li>Choose a model family only after the first three steps.</li>
</ol>

<div class="lesson-pair">
    <div class="lesson-avoid">
        <p>A target that is only known after the decision, such as the final refund amount.</p>
    </div>
    <div class="lesson-prefer">
        <p>A target that is known at decision time, such as the risk score before the sale.</p>
    </div>
</div>

<aside class="callout callout--tip" data-label="Tip">
    <p>If a simple rule already solves the problem, ship the rule and record it as the baseline.</p>
</aside>

<dl class="lesson-glossary">
    <dt>Prediction target</dt>
    <dd>The value the model estimates at the moment the decision is made.</dd>
    <dt>Leakage</dt>
    <dd>Using information at training time that is not available at prediction time.</dd>
</dl>
HTML,
            ),
            $this->topic(
                slug: 'data-and-features',
                title: 'Data & Features',
                lessonTitle: 'Data Quality, Splits, and Feature Engineering',
                description: 'Build datasets that represent the world the model will face.',
                subject: 'AI',
                category: 'ml-foundations',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Data defines the ceiling',
                introParagraph: 'Model choice can improve results at the margin, but data quality, coverage, and leakage determine whether the model can generalize at all.',
                imageSrc: '/images/lessons/ai-machine-learning/data-features.svg',
                imageAlt: 'Diagram of data cleaning, train-validation-test splits, and feature transformations',
                imageCaption: 'Representative splits and leak-free features are prerequisites for valid evaluation.',
                sections: [
                    [
                        'heading' => 'Quality and coverage',
                        'body' => 'Inspect missing values, duplicates, outliers, inconsistent labels, and sampling bias. Understand how each feature is collected and whether it will exist at prediction time. Document data provenance and version datasets so experiments are reproducible. More data helps only when it adds relevant coverage.',
                    ],
                    [
                        'heading' => 'Splitting without leakage',
                        'body' => 'Use training, validation, and test sets. Split by time for temporal problems and by group when records share a user or entity. Fit preprocessing only on training data. A random split on time-series data lets the model see the future and produces optimistic results that collapse in production.',
                    ],
                    [
                        'heading' => 'Feature engineering',
                        'body' => 'Encode categorical variables, scale numeric features where the model requires it, and handle missing values explicitly. Create ratios, aggregates, and time-window features that reflect domain knowledge. For imbalanced classes, consider class weights or resampling, but evaluate with metrics that reflect the decision.',
                    ],
                ],
                callout: 'A model cannot learn signal that the data does not contain.',
                objectives: ['Audit data quality, coverage, and provenance', 'Create leak-free train, validation, and test splits', 'Engineer and preprocess features reproducibly'],
                takeaways: ['Feature availability at prediction time is non-negotiable.', 'Time-based problems need time-based splits.', 'Preprocessing must be fit inside the training pipeline.'],
                basicPairs: [
                    ['Why split time-series data chronologically?', 'Random splits leak future information into training and overstate performance.'],
                    ['Where should preprocessing be fit?', 'On the training data only, then applied to validation and test data.'],
                    ['What is sampling bias?', 'A dataset that over- or under-represents parts of the population the model will encounter.'],
                    ['How should missing values be handled?', 'Explicitly, with a documented strategy that reflects why the data is missing.'],
                ],
                mcq: [
                    'front' => 'Why must time-series data be split chronologically?',
                    'correct' => 'To prevent future information from leaking into training',
                    'distractors' => ['To make the dataset smaller', 'To balance classes and keep every period equally represented'],
                    'explanation' => 'Random splits allow the model to train on later events, which is unavailable in production.',
                ],
                extraHtml: <<<'HTML'
<aside class="lesson-estimate" data-label="Estimate">
    <p>Check the size before you split.</p>
    <p>100,000 rows, 4% label error, 30% missing in one feature → audit first.<br>
    Hold out 20% as test and keep it untouched.</p>
</aside>

<ol class="lesson-steps">
    <li>Profile each column for missing values, duplicates, and range.</li>
    <li>Pick a split that matches production: random, grouped, or time based.</li>
    <li>Fit imputers and encoders inside the training pipeline.</li>
    <li>Freeze a test set and record the data version.</li>
</ol>

<div class="lesson-pair">
    <div class="lesson-avoid">
        <p>A random split that puts the same user in training and in test.</p>
    </div>
    <div class="lesson-prefer">
        <p>A grouped split that keeps every record of one user in one split.</p>
    </div>
</div>

<aside class="callout callout--tip" data-label="Tip">
    <p>If a column is filled after the outcome is known, drop it.</p>
</aside>

<dl class="lesson-glossary">
    <dt>Feature</dt>
    <dd>An input value the model reads at prediction time.</dd>
    <dt>Data leakage</dt>
    <dd>Information in training that the model will not have at prediction time.</dd>
</dl>
HTML,
            ),
            $this->topic(
                slug: 'regression',
                title: 'Regression & Regularization',
                lessonTitle: 'Linear Regression, Loss, and Regularization',
                description: 'Model continuous outcomes and control overfitting.',
                subject: 'AI',
                category: 'supervised-learning',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Fit a line, then question it',
                introParagraph: 'Linear regression predicts a continuous value as a weighted sum of features. Its simplicity makes it a strong baseline and a clear lens for bias, variance, and regularization.',
                imageSrc: '/images/lessons/ai-machine-learning/regression.svg',
                imageAlt: 'Diagram of a regression line, residuals, and ridge versus lasso coefficients',
                imageCaption: 'Residuals reveal systematic error; regularization constrains coefficient size.',
                sections: [
                    [
                        'heading' => 'The model and loss',
                        'body' => 'Linear regression predicts a weighted sum plus an intercept. Ordinary least squares minimizes squared error, which penalizes large residuals heavily. The closed-form solution exists but is not always practical; gradient descent scales to large feature sets. Standardizing features helps optimization and interpretation.',
                    ],
                    [
                        'heading' => 'Assumptions and diagnostics',
                        'body' => 'Inference relies on assumptions such as linearity, independent errors, and homoscedasticity. Plot residuals against predictions and time to find curvature or changing variance. Correlated features make coefficients unstable even when predictions are decent. Outliers can dominate squared loss.',
                    ],
                    [
                        'heading' => 'Regularization',
                        'body' => 'Ridge adds an L2 penalty that shrinks coefficients and stabilizes correlated features. Lasso adds an L1 penalty that can drive coefficients to zero for selection. Elastic net combines both. Tune strength with cross-validation, and standardize features so penalties are applied fairly.',
                    ],
                ],
                callout: 'Regularization trades training fit for generalization.',
                objectives: ['Fit and interpret linear regression', 'Diagnose residual patterns and assumption violations', 'Apply ridge, lasso, and elastic-net regularization'],
                takeaways: ['Squared error is sensitive to outliers.', 'Correlated features destabilize individual coefficients.', 'Penalty strength must be tuned and features standardized.'],
                basicPairs: [
                    ['What does ridge regression add to the loss?', 'An L2 penalty proportional to the squared magnitude of coefficients.'],
                    ['How does lasso differ from ridge?', 'Lasso uses an L1 penalty and can set coefficients exactly to zero.'],
                    ['Why standardize features before regularization?', 'Penalties apply to coefficient size, so unscaled features are penalized unevenly.'],
                    ['What does a curved residual plot suggest?', 'The linear model is missing a nonlinear relationship or an important feature.'],
                ],
                mcq: [
                    'front' => 'Which regularization can perform feature selection?',
                    'correct' => 'Lasso with an L1 penalty',
                    'distractors' => ['Ridge with an L2 penalty', 'Ordinary least squares'],
                    'explanation' => 'L1 regularization can shrink some coefficients exactly to zero.',
                ],
                extraHtml: <<<'HTML'
<aside class="lesson-estimate" data-label="Estimate">
    <p>Estimate the fit cost first.</p>
    <p>1,000 rows, 20 features, ridge → seconds on a laptop.<br>
    Cross-validate 5 folds to choose the penalty strength.</p>
</aside>

<ol class="lesson-steps">
    <li>Standardize the features before you fit a penalty.</li>
    <li>Fit ordinary least squares and keep its score as the baseline.</li>
    <li>Sweep the penalty strength across cross-validation folds.</li>
    <li>Plot residuals against predictions before you trust the score.</li>
</ol>

<div class="lesson-pair">
    <div class="lesson-avoid">
        <p>A coefficient read as a one-unit effect while its features are correlated.</p>
    </div>
    <div class="lesson-prefer">
        <p>A coefficient read together with its scale and its correlation to other features.</p>
    </div>
</div>

<aside class="callout callout--tip" data-label="Tip">
    <p>If two features are near duplicates, keep one and fit again.</p>
</aside>

<dl class="lesson-glossary">
    <dt>Residual</dt>
    <dd>The difference between an observed value and the predicted value.</dd>
    <dt>Shrinkage</dt>
    <dd>The reduction in coefficient size that a penalty applies.</dd>
</dl>
HTML,
            ),
            $this->topic(
                slug: 'classification',
                title: 'Classification & Metrics',
                lessonTitle: 'Logistic Regression and Classification Metrics',
                description: 'Predict classes with thresholds that reflect real costs.',
                subject: 'AI',
                category: 'supervised-learning',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'A classifier outputs a score, not a verdict',
                introParagraph: 'Most classifiers produce probabilities that are converted to labels by a threshold. The threshold and the error costs matter as much as the model.',
                imageSrc: '/images/lessons/ai-machine-learning/classification.svg',
                imageAlt: 'Diagram of a decision boundary, confusion matrix, precision, and recall',
                imageCaption: 'The confusion matrix exposes which kinds of errors the model makes.',
                sections: [
                    [
                        'heading' => 'Logistic regression',
                        'body' => 'Logistic regression applies a sigmoid to a linear score, producing a probability between zero and one. It is trained with log loss, which punishes confident wrong predictions. The decision boundary is linear in the input features, though feature transformations can add curvature.',
                    ],
                    [
                        'heading' => 'Precision, recall, and F1',
                        'body' => 'Precision is the fraction of predicted positives that are correct; recall is the fraction of actual positives found. F1 balances them with a harmonic mean. Accuracy is misleading under class imbalance. Choose a metric that reflects the cost of false positives versus false negatives.',
                    ],
                    [
                        'heading' => 'Thresholds and ranking metrics',
                        'body' => 'ROC-AUC measures ranking across all thresholds; precision-recall AUC is often more informative for rare positives. Calibration asks whether predicted probabilities match observed frequencies. Set the operating threshold from the decision context, not from a default of 0.5.',
                    ],
                ],
                callout: 'Accuracy is misleading when classes are imbalanced.',
                objectives: ['Train and interpret logistic regression', 'Read precision, recall, and confusion matrices', 'Select thresholds and ranking metrics for the decision'],
                takeaways: ['Class balance determines which metrics are meaningful.', 'Precision and recall trade off against each other.', 'A probability model must also be calibrated to be trusted.'],
                basicPairs: [
                    ['What does recall measure?', 'The proportion of actual positives that the model correctly identifies.'],
                    ['When is precision more important than recall?', 'When false positives are costly, such as flagging legitimate transactions as fraud.'],
                    ['What does ROC-AUC measure?', 'The probability that a random positive is ranked above a random negative.'],
                    ['Why is calibration important?', 'A predicted 80 percent risk should correspond to an observed rate near 80 percent if decisions rely on the value.'],
                ],
                mcq: [
                    'front' => 'What does recall measure?',
                    'correct' => 'The share of actual positives that were found',
                    'distractors' => ['The share of predicted positives that are correct', 'The overall accuracy'],
                    'explanation' => 'Recall is true positives divided by all actual positives.',
                ],
                extraHtml: <<<'HTML'
<aside class="lesson-estimate" data-label="Estimate">
    <p>Size the imbalance first.</p>
    <p>1,000 rows with 20 positives → accuracy near 98% means very little.<br>
    Report precision, recall, and the confusion matrix.</p>
</aside>

<ol class="lesson-steps">
    <li>Count positives and negatives before you train.</li>
    <li>Fit logistic regression and read the predicted probabilities.</li>
    <li>Set the threshold from the cost of each error type.</li>
    <li>Report the confusion matrix at that threshold.</li>
</ol>

<div class="lesson-pair">
    <div class="lesson-avoid">
        <p>One accuracy number for a rare class.</p>
    </div>
    <div class="lesson-prefer">
        <p>Precision and recall at the threshold you chose.</p>
    </div>
</div>

<aside class="callout callout--tip" data-label="Tip">
    <p>When the error costs change, move the threshold, not the model.</p>
</aside>

<dl class="lesson-glossary">
    <dt>Precision</dt>
    <dd>The share of predicted positives that are truly positive.</dd>
    <dt>Threshold</dt>
    <dd>The probability value that turns a score into a positive label.</dd>
</dl>
HTML,
            ),
            $this->topic(
                slug: 'evaluation-and-validation',
                title: 'Evaluation & Validation',
                lessonTitle: 'Cross-Validation, Bias, and Leakage',
                description: 'Estimate generalization before a model reaches production.',
                subject: 'AI',
                category: 'supervised-learning',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Validation is a simulation of the future',
                introParagraph: 'A test score is only meaningful if the evaluation data resembles what the model will see. Leakage and unrepresentative splits produce impressive numbers that fail in production.',
                imageSrc: '/images/lessons/ai-machine-learning/evaluation-validation.svg',
                imageAlt: 'Diagram of k-fold cross-validation, learning curves, and leakage pathways',
                imageCaption: 'Grouped and temporal validation prevent related records from crossing splits.',
                sections: [
                    [
                        'heading' => 'Cross-validation',
                        'body' => 'K-fold cross-validation rotates the validation fold and averages results, giving a more stable estimate on small datasets. Stratification preserves class proportions. Group folds keep all records for one entity together; temporal folds respect time order. The test set remains untouched until final evaluation.',
                    ],
                    [
                        'heading' => 'Bias, variance, and learning curves',
                        'body' => 'High bias means the model is too simple and underfits both training and validation. High variance means it fits training but not validation. Learning curves plot performance against training size. More data helps variance; better features or capacity help bias.',
                    ],
                    [
                        'heading' => 'Leakage and experiment design',
                        'body' => 'Leakage enters through target-derived features, preprocessing fit on all data, duplicate records across splits, or time travel. Fix the split and pipeline before tuning. Log the data version, code, and hyperparameters so results are reproducible and comparisons are fair.',
                    ],
                ],
                callout: 'Validate on data that resembles the future.',
                objectives: ['Choose cross-validation strategies for data structure', 'Diagnose bias and variance with learning curves', 'Detect and prevent common leakage paths'],
                takeaways: ['Grouped and temporal splits prevent optimistic estimates.', 'The test set is for final evaluation, not tuning.', 'Reproducible experiments require versioned data and code.'],
                basicPairs: [
                    ['When is GroupKFold needed?', 'When records from the same user or entity must stay in the same fold.'],
                    ['What does a large gap between training and validation error suggest?', 'High variance, or overfitting to the training data.'],
                    ['Why is duplicate data across splits a problem?', 'The model can memorize near-identical examples and appear to generalize when it does not.'],
                    ['What should remain untouched during model selection?', 'The held-out test set.'],
                ],
                mcq: [
                    'front' => 'What does a large training-validation performance gap indicate?',
                    'correct' => 'High variance or overfitting',
                    'distractors' => ['High bias or underfitting', 'Data leakage only'],
                    'explanation' => 'The model fits training data much better than unseen validation data.',
                ],
                extraHtml: <<<'HTML'
<aside class="lesson-estimate" data-label="Estimate">
    <p>Estimate the validation cost first.</p>
    <p>5-fold cross-validation on 50,000 rows and 20 features → minutes in one process.<br>
    Keep the test set for one final score.</p>
</aside>

<ol class="lesson-steps">
    <li>Pick the fold type: random, stratified, grouped, or temporal.</li>
    <li>Fit the full pipeline inside each fold.</li>
    <li>Plot the learning curve to separate bias from variance.</li>
    <li>Score the test set once, after tuning ends.</li>
</ol>

<div class="lesson-pair">
    <div class="lesson-avoid">
        <p>Tuning settings against the test set.</p>
    </div>
    <div class="lesson-prefer">
        <p>Tuning on validation folds and scoring the test set once.</p>
    </div>
</div>

<aside class="callout callout--tip" data-label="Tip">
    <p>Duplicate rows in two folds raise the score. Remove them first.</p>
</aside>

<dl class="lesson-glossary">
    <dt>Cross-validation</dt>
    <dd>Repeatedly holding out one fold to estimate performance.</dd>
    <dt>Learning curve</dt>
    <dd>A plot of training and validation score against training size.</dd>
</dl>
HTML,
            ),
            $this->topic(
                slug: 'trees-and-ensembles',
                title: 'Trees & Ensembles',
                lessonTitle: 'Decision Trees, Random Forests, and Gradient Boosting',
                description: 'Combine simple models into strong tabular predictors.',
                subject: 'AI',
                category: 'supervised-learning',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Trees partition feature space',
                introParagraph: 'A decision tree asks a sequence of feature questions. Single trees are interpretable but unstable; ensembles combine many trees to improve accuracy and robustness.',
                imageSrc: '/images/lessons/ai-machine-learning/trees-ensembles.svg',
                imageAlt: 'Diagram of a decision tree, bagging, and gradient boosting',
                imageCaption: 'Bagging averages independent trees; boosting fits trees to residual errors.',
                sections: [
                    [
                        'heading' => 'Decision trees',
                        'body' => 'A tree splits data to reduce impurity, such as Gini or entropy for classification and variance for regression. Deep trees overfit; depth limits, minimum leaf size, and pruning control complexity. Trees handle nonlinearity and mixed features but can be unstable and biased toward high-cardinality features.',
                    ],
                    [
                        'heading' => 'Bagging and random forests',
                        'body' => 'Bagging trains models on bootstrap samples and averages them, reducing variance. Random forests also sample features at each split, decorrelating trees. They are strong tabular baselines with modest tuning. Out-of-bag samples provide an internal validation estimate.',
                    ],
                    [
                        'heading' => 'Gradient boosting',
                        'body' => 'Boosting fits new trees to the errors of the current ensemble, reducing bias sequentially. Learning rate, tree depth, and number of rounds control the trade-off. XGBoost and LightGBM add regularization and efficient splitting. Feature importance can be misleading under correlated features, so use permutation or SHAP with care.',
                    ],
                ],
                callout: 'Ensembles reduce variance or bias, but not data quality problems.',
                objectives: ['Explain tree splitting and overfitting controls', 'Compare bagging and boosting', 'Tune and interpret tree-based ensembles'],
                takeaways: ['Random forests reduce variance through decorrelated trees.', 'Boosting builds sequentially and can overfit if unregularized.', 'Impurity importance is not causal evidence.'],
                basicPairs: [
                    ['What does a random forest add to bagging?', 'Random feature subsampling at each split to decorrelate trees.'],
                    ['How does gradient boosting train trees?', 'Each new tree fits the residual errors of the current ensemble.'],
                    ['What controls tree overfitting?', 'Maximum depth, minimum samples per leaf, pruning, and regularization.'],
                    ['Why can feature importance mislead?', 'Correlated features can split importance, and importance does not show causal effect.'],
                ],
                mcq: [
                    'front' => 'What is the main effect of bagging?',
                    'correct' => 'It reduces variance by averaging models',
                    'distractors' => ['It always reduces bias', 'It removes the need for validation'],
                    'explanation' => 'Averaging independently trained models smooths unstable predictions.',
                ],
                extraHtml: <<<'HTML'
<aside class="lesson-estimate" data-label="Estimate">
    <p>Start with one tree, then grow the forest.</p>
    <p>10,000 rows, 30 features → a depth-5 tree trains in under a second.<br>
    A 300-tree forest takes seconds and is the stronger baseline.</p>
</aside>

<ol class="lesson-steps">
    <li>Fit one shallow tree and read its first three splits.</li>
    <li>Add a random forest and compare it with the tree.</li>
    <li>Add gradient boosting and tune depth against the learning rate.</li>
    <li>Check importance with permutation, not impurity alone.</li>
</ol>

<div class="lesson-pair">
    <div class="lesson-avoid">
        <p>A deep single tree that memorises each training row.</p>
    </div>
    <div class="lesson-prefer">
        <p>A forest or a boosted model with depth and leaf limits.</p>
    </div>
</div>

<aside class="callout callout--tip" data-label="Tip">
    <p>Lower the learning rate and add more rounds to keep the same fit.</p>
</aside>

<dl class="lesson-glossary">
    <dt>Bagging</dt>
    <dd>Training many models on resampled data and averaging the results.</dd>
    <dt>Boosting</dt>
    <dd>Fitting each new model to the errors of the current ensemble.</dd>
</dl>
HTML,
            ),
            $this->topic(
                slug: 'neural-networks',
                title: 'Neural Networks',
                lessonTitle: 'Neural Networks, Backpropagation, and Training',
                description: 'Understand how layered models learn representations.',
                subject: 'AI',
                category: 'neural-networks',
                estimatedMinutes: 36,
                lessonMinutes: 22,
                introHeading: 'Layers compose transformations',
                introParagraph: 'A neural network stacks linear transformations with nonlinear activations. Backpropagation computes gradients, and an optimizer adjusts weights to reduce loss.',
                imageSrc: '/images/lessons/ai-machine-learning/neural-networks.svg',
                imageAlt: 'Diagram of input, hidden, and output layers with forward and backward passes',
                imageCaption: 'Forward passes produce predictions; backward passes propagate gradients.',
                sections: [
                    [
                        'heading' => 'Architecture and forward pass',
                        'body' => 'Each layer computes a weighted sum plus bias, followed by a nonlinear activation. ReLU is common for hidden layers; sigmoid or softmax suits binary and multiclass outputs. Depth lets the network compose features. Width and depth increase capacity but also compute cost and overfitting risk.',
                    ],
                    [
                        'heading' => 'Loss, backpropagation, and optimizers',
                        'body' => 'The loss measures prediction error. Backpropagation applies the chain rule to compute each weight\'s gradient. Stochastic gradient descent updates weights from mini-batches; Adam adapts per-parameter learning rates. Learning rate is the most consequential hyperparameter, affecting convergence and stability.',
                    ],
                    [
                        'heading' => 'Regularization and training practice',
                        'body' => 'Use validation loss to detect overfitting. Dropout, weight decay, early stopping, and data augmentation regularize training. Batch normalization can stabilize optimization. Initialize weights sensibly, monitor gradient norms, and tune systematically rather than changing many settings at once.',
                    ],
                ],
                callout: 'Depth adds representation power, not automatic generalization.',
                objectives: ['Explain forward propagation and activation functions', 'Describe backpropagation and gradient descent', 'Apply regularization and training diagnostics'],
                takeaways: ['Nonlinear activations let networks model complex functions.', 'Backpropagation is automatic differentiation of the loss.', 'Validation curves guide regularization and early stopping.'],
                basicPairs: [
                    ['Why is a nonlinear activation required?', 'Without it, stacked linear layers collapse into a single linear transformation.'],
                    ['What does backpropagation compute?', 'The gradient of the loss with respect to each parameter.'],
                    ['What does dropout do?', 'Randomly deactivates units during training to reduce overfitting.'],
                    ['Why is the learning rate critical?', 'Too high causes divergence; too low makes training slow or stuck.'],
                ],
                mcq: [
                    'front' => 'Why do neural networks need nonlinear activations?',
                    'correct' => 'To represent nonlinear functions beyond a single linear transformation',
                    'distractors' => ['To reduce the number of parameters in each layer sharply', 'To eliminate the need for gradients'],
                    'explanation' => 'Without nonlinearity, composed linear layers remain linear.',
                ],
                extraHtml: <<<'HTML'
<aside class="lesson-estimate" data-label="Estimate">
    <p>Estimate the run before you tune.</p>
    <p>50,000 rows, 3 hidden layers, batch 64 → one epoch in seconds on a GPU.<br>
    Watch validation loss for 10 epochs before you change the architecture.</p>
</aside>

<ol class="lesson-steps">
    <li>Set the input shape, the output shape, and the loss for the task.</li>
    <li>Start with one hidden layer and a small learning rate.</li>
    <li>Plot training and validation loss on the same axis.</li>
    <li>Add regularization only when validation loss turns upward.</li>
</ol>

<div class="lesson-pair">
    <div class="lesson-avoid">
        <p>A stack of linear layers with no activation between them.</p>
    </div>
    <div class="lesson-prefer">
        <p>A nonlinear activation after every hidden layer.</p>
    </div>
</div>

<aside class="callout callout--tip" data-label="Tip">
    <p>Divide the learning rate by ten when the loss oscillates.</p>
</aside>

<dl class="lesson-glossary">
    <dt>Backpropagation</dt>
    <dd>The method that computes each weight's gradient from the loss.</dd>
    <dt>Epoch</dt>
    <dd>One full pass over the training data.</dd>
</dl>
HTML,
            ),
            $this->topic(
                slug: 'transformers-and-llms',
                title: 'Transformers & LLMs',
                lessonTitle: 'Transformers, Attention, and Large Language Models',
                description: 'Understand the architecture behind modern language systems.',
                subject: 'AI',
                category: 'neural-networks',
                estimatedMinutes: 36,
                lessonMinutes: 22,
                introHeading: 'Attention connects tokens directly',
                introParagraph: 'Transformers process sequences using attention, which lets each token weigh information from others. This parallelizable design enabled large-scale pretraining and the modern LLM ecosystem.',
                imageSrc: '/images/lessons/ai-machine-learning/transformers-llms.svg',
                imageAlt: 'Diagram of tokenization, embeddings, self-attention, and transformer blocks',
                imageCaption: 'Self-attention mixes information across tokens at every layer.',
                sections: [
                    [
                        'heading' => 'Tokens, embeddings, and attention',
                        'body' => 'Text is split into tokens and mapped to vectors. Self-attention computes queries, keys, and values so each position can aggregate relevant context. Multi-head attention captures different relationships. Positional information is injected because attention alone is order-agnostic.',
                    ],
                    [
                        'heading' => 'Pretraining and adaptation',
                        'body' => 'Decoders are pretrained to predict the next token on large corpora, learning statistical structure rather than grounded facts. Instruction tuning and preference optimization shape behaviour. Fine-tuning adapts a model to a domain; retrieval can supply current knowledge without retraining.',
                    ],
                    [
                        'heading' => 'Prompting and limitations',
                        'body' => 'Prompts provide instructions and context within a limited window. The model predicts plausible tokens and can hallucinate, so high-stakes outputs need retrieval, verification, or tool use. Context length, latency, cost, and data privacy constrain production design.',
                    ],
                ],
                callout: 'An LLM predicts tokens; it does not verify truth.',
                objectives: ['Explain tokens, embeddings, and self-attention', 'Distinguish pretraining, fine-tuning, and prompting', 'Recognize hallucination and context limits'],
                takeaways: ['Attention aggregates context across positions.', 'Pretraining learns language structure, not guaranteed facts.', 'Grounding and verification are application responsibilities.'],
                basicPairs: [
                    ['What does self-attention let a token do?', 'Weigh and aggregate information from other tokens in the context.'],
                    ['Why is positional information needed?', 'Attention alone does not encode token order.'],
                    ['What is a hallucination?', 'Fluent output that is not supported by facts or the provided context.'],
                    ['When is fine-tuning preferable to prompting?', 'When behaviour or domain style must be adapted consistently and training data is available.'],
                ],
                mcq: [
                    'front' => 'Why is positional information added to transformer inputs?',
                    'correct' => 'Attention alone does not encode token order',
                    'distractors' => ['To reduce vocabulary size', 'To prevent all hallucinations'],
                    'explanation' => 'Positional encodings let the model distinguish sequences with the same tokens in different orders.',
                ],
                extraHtml: <<<'HTML'
<aside class="lesson-estimate" data-label="Estimate">
    <p>Size the window before you write the prompt.</p>
    <p>A 4,000-token window with 8,000 tokens of context → the tail is cut off.<br>
    Fit the instruction, the context, and the answer in one window.</p>
</aside>

<ol class="lesson-steps">
    <li>Tokenize a sample and measure the real token count.</li>
    <li>Reserve room for the answer inside the window.</li>
    <li>Supply facts through retrieval, not through model memory.</li>
    <li>Check every high-stakes claim against a source.</li>
</ol>

<div class="lesson-pair">
    <div class="lesson-avoid">
        <p>Fluent output accepted as a verified fact.</p>
    </div>
    <div class="lesson-prefer">
        <p>A cited source for each high-stakes claim.</p>
    </div>
</div>

<aside class="callout callout--tip" data-label="Tip">
    <p>Long prompts cost more per call. Trim the context before you raise the limit.</p>
</aside>

<dl class="lesson-glossary">
    <dt>Token</dt>
    <dd>The unit of text that a language model reads and predicts.</dd>
    <dt>Hallucination</dt>
    <dd>Fluent output that no source supports.</dd>
</dl>
HTML,
            ),
            $this->topic(
                slug: 'embeddings-rag-and-agents',
                title: 'Embeddings, RAG & Agents',
                lessonTitle: 'Embeddings, Retrieval-Augmented Generation, and Tool Use',
                description: 'Ground language models in external knowledge and actions.',
                subject: 'AI',
                category: 'neural-networks',
                estimatedMinutes: 36,
                lessonMinutes: 22,
                introHeading: 'Retrieval supplies what the model does not know',
                introParagraph: 'Embeddings map content to vectors so semantically similar items are close. Retrieval-augmented generation uses that similarity to supply relevant context before the model answers.',
                imageSrc: '/images/lessons/ai-machine-learning/embeddings-rag.svg',
                imageAlt: 'Diagram of embeddings, vector search, retrieved context, and a grounded answer',
                imageCaption: 'Chunking, retrieval quality, and citation determine whether RAG is trustworthy.',
                sections: [
                    [
                        'heading' => 'Embeddings and vector search',
                        'body' => 'An embedding model converts text, images, or audio into vectors. Cosine similarity or dot product ranks nearby items. Vector databases add approximate nearest-neighbour indexes for scale. Embedding models have limits and biases, and domain-specific data may need a tuned model.',
                    ],
                    [
                        'heading' => 'Building RAG',
                        'body' => 'Chunk documents with enough context and metadata to support retrieval. Embed chunks, retrieve top candidates, optionally rerank, and pass only relevant context to the model. Require citations and test retrieval separately from generation. Poor chunking or missing documents cannot be fixed by a better prompt.',
                    ],
                    [
                        'heading' => 'Tools and agents',
                        'body' => 'Tool calling lets a model request structured actions such as search or database queries. An agent loops through reasoning and tool use, which adds power and risk. Constrain tools with least privilege, validate arguments, cap iterations, and keep a human in the loop for consequential actions.',
                    ],
                ],
                callout: 'Retrieval quality bounds RAG quality.',
                objectives: ['Explain embeddings and vector similarity search', 'Design chunking, retrieval, and grounding for RAG', 'Constrain tool-using agents with guardrails'],
                takeaways: ['Chunking and metadata are core RAG design decisions.', 'Evaluate retrieval and generation independently.', 'Agents need scoped tools, validation, and iteration limits.'],
                basicPairs: [
                    ['What does an embedding represent?', 'A dense vector that places semantically similar content near each other.'],
                    ['Why evaluate retrieval separately from generation?', 'The model cannot answer from context it never received; retrieval failures need different fixes.'],
                    ['What is reranking?', 'Reordering retrieved candidates with a more precise model before passing context to the generator.'],
                    ['How should agent tools be secured?', 'Least-privilege permissions, argument validation, audit logging, and limits on loop iterations.'],
                ],
                mcq: [
                    'front' => 'What primarily bounds the quality of a RAG answer?',
                    'correct' => 'The relevance and completeness of retrieved context',
                    'distractors' => ['The size of the model vocabulary', 'The temperature setting alone'],
                    'explanation' => 'Generation can only ground itself in context that retrieval supplies.',
                ],
                extraHtml: <<<'HTML'
<aside class="lesson-estimate" data-label="Estimate">
    <p>Estimate the context cost first.</p>
    <p>10,000 chunks at 200 tokens → 20 retrieved chunks add about 4,000 tokens per answer.<br>
    Rerank to 5 chunks before you call the model.</p>
</aside>

<ol class="lesson-steps">
    <li>Chunk the documents with their headings and source metadata.</li>
    <li>Embed the chunks and store each vector with its metadata.</li>
    <li>Retrieve candidates, then rerank them with a stronger model.</li>
    <li>Require a citation and test retrieval apart from generation.</li>
</ol>

<div class="lesson-pair">
    <div class="lesson-avoid">
        <p>Sending every retrieved chunk to the model.</p>
    </div>
    <div class="lesson-prefer">
        <p>Reranking to the few chunks that answer the question.</p>
    </div>
</div>

<aside class="callout callout--tip" data-label="Tip">
    <p>When an answer is wrong, test the retrieval before you change the prompt.</p>
</aside>

<dl class="lesson-glossary">
    <dt>Embedding</dt>
    <dd>A vector that places similar content close together.</dd>
    <dt>Reranking</dt>
    <dd>Reordering retrieved candidates with a more precise model.</dd>
</dl>
HTML,
            ),
            $this->topic(
                slug: 'mlops-and-monitoring',
                title: 'MLOps & Monitoring',
                lessonTitle: 'MLOps: Deployment, Versioning, and Drift',
                description: 'Operate models as versioned, monitored production systems.',
                subject: 'AI',
                category: 'ai-production',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'A model is a dependency with behaviour',
                introParagraph: 'Production models depend on data, features, code, and infrastructure. MLOps applies versioning, testing, deployment, and monitoring so those dependencies remain controllable.',
                imageSrc: '/images/lessons/ai-machine-learning/mlops-monitoring.svg',
                imageAlt: 'Diagram of model registry, serving, monitoring, and retraining loop',
                imageCaption: 'Versioned artifacts and drift monitoring close the loop from training to production.',
                sections: [
                    [
                        'heading' => 'Packaging and serving',
                        'body' => 'Register models with versioned artifacts, preprocessing code, and environment dependencies. Batch inference suits periodic scoring; online serving requires low latency and availability. Shadow deployments and canaries limit risk. Record the model version that produced every prediction for debugging and audit.',
                    ],
                    [
                        'heading' => 'Data and concept drift',
                        'body' => 'Data drift means input distributions change; concept drift means the relationship between inputs and target changes. Monitor feature distributions, prediction distributions, and delayed ground-truth performance. Drift does not always require retraining, but it requires investigation and a defined response.',
                    ],
                    [
                        'heading' => 'Retraining and governance',
                        'body' => 'Automate data validation, training, evaluation, and promotion with reproducible pipelines. Gate promotion on quality and fairness checks. Keep an audit trail of datasets, code, parameters, and approvals. Retraining can introduce regressions, so compare against the current production model before rollout.',
                    ],
                ],
                callout: 'A model is a living dependency, not a one-time artifact.',
                objectives: ['Package, version, and deploy models safely', 'Monitor drift and production performance', 'Design a governed retraining pipeline'],
                takeaways: ['Predictions must be traceable to an exact model version.', 'Ground truth may arrive late, so proxy metrics matter.', 'Retraining needs the same evaluation gates as initial training.'],
                basicPairs: [
                    ['What is concept drift?', 'A change in the relationship between input features and the target outcome.'],
                    ['Why use a shadow deployment?', 'To observe a new model on live traffic without affecting user-facing decisions.'],
                    ['What belongs in a model registry?', 'Versioned model artifacts, metadata, metrics, and lineage to training code and data.'],
                    ['Why monitor delayed labels?', 'True performance may not be known immediately, but delayed outcomes validate the model over time.'],
                ],
                mcq: [
                    'front' => 'What is concept drift?',
                    'correct' => 'A change in the input-to-target relationship',
                    'distractors' => ['A change in server hardware', 'A rise in API latency'],
                    'explanation' => 'Concept drift means the mapping the model learned no longer matches reality.',
                ],
                extraHtml: <<<'HTML'
<aside class="lesson-estimate" data-label="Estimate">
    <p>Size the monitoring load first.</p>
    <p>One prediction per second → 86,400 rows a day to store and compare.<br>
    Log the model version with every row.</p>
</aside>

<ol class="lesson-steps">
    <li>Register the model with its preprocessing code and its version.</li>
    <li>Serve it behind a shadow or a canary before full traffic.</li>
    <li>Monitor the input distributions and the prediction distributions.</li>
    <li>Compare against the live model before you promote a retrain.</li>
</ol>

<div class="lesson-pair">
    <div class="lesson-avoid">
        <p>A live model replaced with no shadow run and no rollback path.</p>
    </div>
    <div class="lesson-prefer">
        <p>A canary release with a tested rollback path.</p>
    </div>
</div>

<aside class="callout callout--tip" data-label="Tip">
    <p>Decide the response to a drift alert before the alert fires.</p>
</aside>

<dl class="lesson-glossary">
    <dt>Data drift</dt>
    <dd>A change in the distribution of the model inputs.</dd>
    <dt>Model registry</dt>
    <dd>The store of versioned model artifacts and their metadata.</dd>
</dl>
HTML,
            ),
            $this->topic(
                slug: 'responsible-ai-and-governance',
                title: 'Responsible AI & Governance',
                lessonTitle: 'Bias, Privacy, Explainability, and AI Governance',
                description: 'Ship AI systems with accountability for their impact.',
                subject: 'AI',
                category: 'ai-production',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Models inherit the world in their data',
                introParagraph: 'AI systems can encode bias, expose private information, and make consequential decisions without explanation. Responsible AI makes those risks explicit and governed.',
                imageSrc: '/images/lessons/ai-machine-learning/responsible-ai.svg',
                imageAlt: 'Diagram of fairness metrics, privacy controls, explainability, and human oversight',
                imageCaption: 'Fairness, privacy, and oversight are design constraints, not post-hoc reports.',
                sections: [
                    [
                        'heading' => 'Bias and fairness',
                        'body' => 'Bias enters through sampling, labels, features, and optimization objectives. Fairness definitions can conflict: demographic parity, equal opportunity, and calibration may not all hold at once. Choose metrics tied to the decision and affected groups, document trade-offs, and involve domain experts and stakeholders.',
                    ],
                    [
                        'heading' => 'Privacy and data protection',
                        'body' => 'Collect the minimum personal data necessary and define retention. De-identification reduces but does not eliminate re-identification risk. Models can memorize training data, especially rare or sensitive examples. Apply access control, encryption, and privacy reviews to training and inference data.',
                    ],
                    [
                        'heading' => 'Explainability and oversight',
                        'body' => 'Some decisions require interpretable models or post-hoc explanations. Explanations can be unstable or misleading, so pair them with evaluation and human review. Define accountability, appeal paths, and monitoring for harmful outcomes. Regulation may require impact assessments and documented risk controls.',
                    ],
                ],
                callout: 'Fairness is a product decision with measurable trade-offs.',
                objectives: ['Identify sources of bias in data and models', 'Apply privacy minimization and protection controls', 'Design explanation, oversight, and accountability mechanisms'],
                takeaways: ['Fairness metrics encode different values and can conflict.', 'De-identification is not absolute anonymity.', 'High-stakes decisions need appeal and human oversight.'],
                basicPairs: [
                    ['Why can fairness metrics conflict?', 'Different definitions optimize different outcomes, such as equal selection rates versus equal error rates.'],
                    ['What is data minimization?', 'Collecting and retaining only the personal data necessary for a defined purpose.'],
                    ['Why can explanations be misleading?', 'Post-hoc explanations may approximate model behaviour and can be unstable across similar inputs.'],
                    ['What should accompany a high-stakes AI decision?', 'Human oversight, an appeal path, and documented accountability.'],
                ],
                mcq: [
                    'front' => 'Why can fairness metrics conflict?',
                    'correct' => 'They encode different definitions of fair treatment',
                    'distractors' => ['They all measure accuracy', 'They only apply to regression models and rankings'],
                    'explanation' => 'Equal selection rates and equal error rates can require incompatible model behaviour.',
                ],
                extraHtml: <<<'HTML'
<aside class="lesson-estimate" data-label="Estimate">
    <p>Size the review before launch.</p>
    <p>One high-stakes decision a day and 5 affected groups → 5 error rates to report.<br>
    Write down the trade-off you accept for each group.</p>
</aside>

<ol class="lesson-steps">
    <li>List the affected groups and the decision each group sees.</li>
    <li>Choose fairness metrics and report them per group.</li>
    <li>Remove the personal data the decision does not need.</li>
    <li>Write the appeal path and name the owner.</li>
</ol>

<div class="lesson-pair">
    <div class="lesson-avoid">
        <p>One accuracy number for all groups.</p>
    </div>
    <div class="lesson-prefer">
        <p>Error rates reported for each affected group.</p>
    </div>
</div>

<aside class="callout callout--tip" data-label="Tip">
    <p>If you cannot explain a rejection to the person affected, add human review.</p>
</aside>

<dl class="lesson-glossary">
    <dt>Demographic parity</dt>
    <dd>Equal positive rates across groups.</dd>
    <dt>Data minimisation</dt>
    <dd>Collecting only the personal data that the purpose needs.</dd>
</dl>
HTML,
            ),
            $this->topic(
                slug: 'computer-vision-and-multimodal',
                title: 'Vision & Multimodal AI',
                lessonTitle: 'Computer Vision, Detection, and Multimodal Models',
                description: 'Extend learning from text to images and combined modalities.',
                subject: 'AI',
                category: 'neural-networks',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Pixels become features',
                introParagraph: 'Convolutional and vision transformer models learn spatial representations. Multimodal models align images, text, and audio in shared embedding spaces.',
                imageSrc: '/images/lessons/ai-machine-learning/vision-multimodal.svg',
                imageAlt: 'Diagram of convolution, detection boxes, segmentation masks, and multimodal embeddings',
                imageCaption: 'Classification, detection, and segmentation answer increasingly detailed visual questions.',
                sections: [
                    [
                        'heading' => 'Image models',
                        'body' => 'Convolutions exploit local spatial structure with shared filters. Vision transformers split images into patches and apply attention. Data augmentation, pretraining, and transfer learning compensate for limited labelled data. Normalize inputs and match preprocessing exactly between training and serving.',
                    ],
                    [
                        'heading' => 'Detection and segmentation',
                        'body' => 'Classification predicts a label; object detection predicts boxes and classes; semantic segmentation labels every pixel; instance segmentation separates individual objects. Metrics such as IoU and mAP evaluate localisation. Class imbalance and small objects are common failure modes.',
                    ],
                    [
                        'heading' => 'Multimodal learning',
                        'body' => 'Contrastive models align matching image-text pairs in a shared embedding space, enabling zero-shot classification and retrieval. Multimodal LLMs combine visual encoders with language models. Evaluate grounding and hallucination carefully, because fluent descriptions can invent details not present in the image.',
                    ],
                ],
                callout: 'Every modality adds both signal and a new failure surface.',
                objectives: ['Explain convolution and vision transformer representations', 'Distinguish classification, detection, and segmentation', 'Evaluate multimodal grounding and retrieval'],
                takeaways: ['Spatial inductive biases shape vision architectures.', 'Detection and segmentation require localisation metrics.', 'Multimodal fluency does not guarantee visual grounding.'],
                basicPairs: [
                    ['What does object detection predict beyond a class?', 'A bounding box locating each detected object.'],
                    ['What does IoU measure?', 'The overlap between predicted and ground-truth boxes relative to their union.'],
                    ['What enables zero-shot image classification in multimodal models?', 'A shared embedding space aligning images and text descriptions.'],
                    ['Why can multimodal models hallucinate?', 'The language component may generate plausible details not supported by the visual input.'],
                ],
                mcq: [
                    'front' => 'What does object detection add to classification?',
                    'correct' => 'Localisation of each object with a bounding box',
                    'distractors' => ['A segmentation mask for every pixel', 'A text caption only'],
                    'explanation' => 'Detection predicts both class labels and spatial boxes.',
                ],
                extraHtml: <<<'HTML'
<aside class="lesson-estimate" data-label="Estimate">
    <p>Estimate the image cost first.</p>
    <p>5,000 images at 512 pixels → a small model trains in minutes on a GPU.<br>
    Resize once and keep training and serving identical.</p>
</aside>

<ol class="lesson-steps">
    <li>Normalize image size and colour before training.</li>
    <li>Compare a pretrained backbone with a new output layer against the baseline.</li>
    <li>Measure IoU and mAP when boxes or masks are the output.</li>
    <li>Check that each caption is grounded in the image.</li>
</ol>

<div class="lesson-pair">
    <div class="lesson-avoid">
        <p>A different resize or crop at serving time.</p>
    </div>
    <div class="lesson-prefer">
        <p>The same preprocessing in training and in serving.</p>
    </div>
</div>

<aside class="callout callout--tip" data-label="Tip">
    <p>Small objects fail first. Add examples before you add capacity.</p>
</aside>

<dl class="lesson-glossary">
    <dt>IoU</dt>
    <dd>The overlap of the predicted and true boxes divided by their union.</dd>
    <dt>Grounding</dt>
    <dd>Tying model output to evidence in the input.</dd>
</dl>
HTML,
            ),
        ];
    }
}
