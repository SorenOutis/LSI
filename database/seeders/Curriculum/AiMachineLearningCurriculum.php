<?php

namespace Database\Seeders\Curriculum;

class AiMachineLearningCurriculum extends CourseCurriculum
{
    public function course(): array
    {
        return [
            'name' => 'AI & Machine Learning Foundations',
            'description' => 'Build an intuitive, practical foundation in machine learning, deep learning, transformers, LLMs, and retrieval-augmented generation (RAG).',
            'module_title' => 'AI & ML Core Track',
            'module_description' => 'Twelve visual lessons from classical ML and evaluation metrics to transformers and RAG.',
            'learner_badge_name' => 'AI & ML Foundations Graduate',
            'learner_badge_description' => 'Completed all 12 lessons in AI & Machine Learning Foundations.',
        ];
    }

    public function categories(): array
    {
        return [
            [
                'name' => 'Machine Learning',
                'slug' => 'machine-learning',
                'description' => 'Classical models, feature engineering, evaluation metrics and optimisation.',
                'sort_order' => 9,
            ],
            [
                'name' => 'Deep Learning & LLMs',
                'slug' => 'deep-learning-llms',
                'description' => 'Neural networks, CNNs, Transformers, embeddings and RAG pipelines.',
                'sort_order' => 10,
            ],
        ];
    }

    public function topics(): array
    {
        return [
            [
                'slug' => 'machine-learning-problem-types',
                'title' => 'Machine Learning Problem Types',
                'lesson_title' => 'What Is Machine Learning? Supervised, Unsupervised & RL',
                'description' => 'Frame real problems into supervised, unsupervised, self-supervised, or reinforcement learning.',
                'subject' => 'AI & Machine Learning',
                'category' => 'machine-learning',
                'estimated_minutes' => 30,
                'lesson_minutes' => 15,
                'content' => $this->buildLessonHtml(
                    'Learning patterns from data instead of hand-coded rules',
                    'Traditional software applies explicit if/else rules written by humans. Machine learning fits a mathematical model to examples so it can generalise to unseen inputs.',
                    '/images/lessons/ai-ml/ml-problem-types.svg',
                    'Grid of four ML paradigms: Supervised, Unsupervised, Self-Supervised, and Reinforcement Learning',
                    'The data you have (labels, raw text, or reward signals) determines which learning paradigm fits.',
                    [
                        [
                            'heading' => 'Regression vs. classification',
                            'body' => 'Within supervised learning, <strong>regression</strong> predicts a continuous number (like temperature or price), while <strong>classification</strong> predicts a discrete category (like spam vs. not spam).',
                        ],
                        [
                            'heading' => 'When NOT to use ML',
                            'body' => 'If a problem has exact deterministic rules (tax brackets, grade cutoffs), plain code is simpler, cheaper, and 100% auditable.',
                        ],
                    ],
                    'Always ask first: what exact output am I predicting, and do I have reliable ground-truth examples?',
                    [
                        'Supervised learning trains on labelled input–output pairs.',
                        'Unsupervised learning discovers clusters or structure without labels.',
                        'Self-supervised learning drives modern foundation models and LLMs.',
                    ],
                ),
                'objectives' => [
                    'Distinguish supervised, unsupervised, self-supervised, and reinforcement learning.',
                    'Separate regression tasks from classification tasks.',
                    'Recognise when deterministic rules are better than ML.',
                ],
                'key_takeaways' => [
                    'Supervised learning predicts known targets; unsupervised finds hidden structure.',
                    'Regression outputs numbers; classification outputs categories.',
                    'Reinforcement learning optimises sequential decisions from rewards.',
                ],
                'cards' => $this->buildCards(
                    [
                        ['What is the difference between regression and classification?', 'Regression predicts a continuous numeric value; classification predicts a discrete class label.'],
                        ['How does self-supervised learning train without human labels?', 'It constructs training targets directly from the data itself, such as predicting the next token in text.'],
                        ['What drives learning in reinforcement learning?', 'An agent interacts with an environment and adjusts its policy to maximise cumulative reward.'],
                    ],
                    [
                        'front' => 'Grouping customers into segments without pre-existing labels is an example of:',
                        'correct' => 'Unsupervised learning',
                        'distractors' => ['Supervised classification', 'Reinforcement learning'],
                        'explanation' => 'Clustering unlabelled data to discover natural groups is classic unsupervised learning.',
                    ],
                ),
            ],
            [
                'slug' => 'data-prep-and-feature-engineering',
                'title' => 'Data Prep & Feature Engineering',
                'lesson_title' => 'Data Preparation, Splitting, and Preventing Leakage',
                'description' => 'Clean datasets, encode features, and split train/val/test without leaking target information.',
                'subject' => 'AI & Machine Learning',
                'category' => 'machine-learning',
                'estimated_minutes' => 30,
                'lesson_minutes' => 15,
                'content' => $this->buildLessonHtml(
                    'Better data beats fancier models',
                    'Real datasets have missing values, inconsistent units, duplicates, and skewed distributions. Feature engineering turns raw columns into clean numeric signals a model can actually learn from.',
                    '/images/lessons/ai-ml/data-prep-features.svg',
                    'Data preparation pipeline: Clean Data, Split First, Transform on Train Only, and Train & Eval',
                    'Splitting before scaling or imputing prevents test-set statistics from leaking into training.',
                    [
                        [
                            'heading' => 'Train, validation, and test splits',
                            'body' => 'Train fits weights, validation tunes hyperparameters and model choices, and the held-out test set is touched once at the end to measure honest generalisation.',
                        ],
                        [
                            'heading' => 'Data leakage',
                            'body' => 'Leakage happens when information from the future or the test split sneaks into training features — producing inflated offline scores that collapse in production.',
                        ],
                    ],
                    'Fit every imputer, scaler, and encoder on the training split ONLY, then apply the learned transform to validation and test.',
                    [
                        'Always split train, validation, and test before preprocessing.',
                        'Use validation for model selection and keep test strictly held out.',
                        'Guard against data leakage from future timestamps or target proxies.',
                    ],
                ),
                'objectives' => [
                    'Explain the roles of training, validation, and test splits.',
                    'Identify and prevent data leakage during preprocessing.',
                    'Apply basic scaling and categorical encoding cleanly.',
                ],
                'key_takeaways' => [
                    'Never fit scalers or encoders on the full dataset before splitting.',
                    'Clean, leak-free data matters more than model complexity.',
                    'The test set must stay untouched until final evaluation.',
                ],
                'cards' => $this->buildCards(
                    [
                        ['Why must you split train and test BEFORE fitting a feature scaler?', 'Fitting a scaler on the whole dataset leaks test-set mean/variance into training and inflates evaluation scores.'],
                        ['What is the role of the validation split?', 'To compare candidate models and tune hyperparameters without contaminating the final held-out test set.'],
                        ['What is data leakage?', 'When information from outside the training set (such as future values or test statistics) accidentally enters model training.'],
                    ],
                    [
                        'front' => 'Which dataset split should only be used once at the very end to estimate real-world performance?',
                        'correct' => 'The test split',
                        'distractors' => ['The training split', 'The validation split'],
                        'explanation' => 'Keeping the test set strictly held out ensures an unbiased estimate of generalisation.',
                    ],
                ),
            ],
            [
                'slug' => 'linear-and-logistic-regression',
                'title' => 'Linear & Logistic Regression',
                'lesson_title' => 'Linear Regression and Logistic Classification',
                'description' => 'Build strong, interpretable baselines for continuous prediction and binary classification.',
                'subject' => 'AI & Machine Learning',
                'category' => 'machine-learning',
                'estimated_minutes' => 30,
                'lesson_minutes' => 15,
                'content' => $this->buildLessonHtml(
                    'Start every ML project with a linear baseline',
                    'Linear models are fast, transparent, and surprisingly competitive on tabular data. Each learned weight directly tells you the direction and strength of a feature’s contribution.',
                    '/images/lessons/ai-ml/linear-logistic-regression.svg',
                    'Comparison of Linear Regression (continuous MSE) and Logistic Regression (sigmoid probability and log loss)',
                    'Despite its name, logistic regression is a classification algorithm that outputs probabilities between 0 and 1.',
                    [
                        [
                            'heading' => 'The sigmoid squashing function',
                            'body' => 'Logistic regression computes a linear score <code>z = w·x + b</code> and applies <code>σ(z) = 1 / (1 + e⁻ᶻ)</code> to turn any real number into a probability, then applies a decision threshold.',
                        ],
                        [
                            'heading' => 'Choosing the threshold',
                            'body' => 'The default threshold is 0.5, but you can lower it when missing a positive case is costly (higher recall) or raise it when false alarms are costly (higher precision).',
                        ],
                    ],
                    'Always benchmark a simple linear or logistic baseline before moving to deep neural networks.',
                    [
                        'Linear regression predicts continuous numbers using MSE loss.',
                        'Logistic regression predicts class probabilities via sigmoid and log loss.',
                        'Adjusting the probability threshold tunes the precision–recall trade-off.',
                    ],
                ),
                'objectives' => [
                    'Contrast linear regression and logistic regression outputs and loss functions.',
                    'Explain how the sigmoid function maps scores to probabilities.',
                    'Tune classification decision thresholds for business goals.',
                ],
                'key_takeaways' => [
                    'Logistic regression is for classification, not continuous regression.',
                    'Weights in linear models are directly interpretable.',
                    'Threshold choice controls precision vs. recall.',
                ],
                'cards' => $this->buildCards(
                    [
                        ['Why is logistic regression used for classification despite having "regression" in its name?', 'It models the log-odds linearly and passes the score through a sigmoid function to output a class probability between 0 and 1.'],
                        ['What loss function does standard linear regression minimise?', 'Mean Squared Error (MSE).'],
                        ['How does lowering the classification threshold from 0.5 to 0.3 affect recall?', 'It predicts positive more often, which increases recall while typically lowering precision.'],
                    ],
                    [
                        'front' => 'Which activation function maps a linear score z into a (0, 1) probability in logistic regression?',
                        'correct' => 'Sigmoid',
                        'distractors' => ['ReLU', 'Step function'],
                        'explanation' => 'The sigmoid function σ(z) = 1 / (1 + e⁻ᶻ) smoothly converts any real number into a probability.',
                    ],
                ),
            ],
            [
                'slug' => 'decision-trees-and-random-forests',
                'title' => 'Decision Trees & Random Forests',
                'lesson_title' => 'Tree Models: Splits, Random Forests, and Gradient Boosting',
                'description' => 'Learn how trees partition feature space and why ensembles dominate tabular datasets.',
                'subject' => 'AI & Machine Learning',
                'category' => 'machine-learning',
                'estimated_minutes' => 35,
                'lesson_minutes' => 15,
                'content' => $this->buildLessonHtml(
                    'Asking the most informative questions first',
                    'A decision tree recursively splits data on feature thresholds that best separate classes (measured by Gini impurity or entropy). Trees handle non-linear interactions and unscaled features naturally.',
                    '/images/lessons/ai-ml/decision-trees-forests.svg',
                    'Flow from Root Split and Leaf Nodes to Random Forest bootstrap sampling and Ensemble Vote',
                    'Single unconstrained trees memorise noise; ensembles combine many trees to generalise reliably.',
                    [
                        [
                            'heading' => 'Bagging vs. boosting',
                            'body' => '<strong>Random Forests (bagging)</strong> train many independent trees on random subsets of rows and features and average their predictions to cut variance. <strong>Gradient Boosting</strong> trains shallow trees sequentially, where each new tree corrects the previous ensemble’s errors.',
                        ],
                    ],
                    'On structured tabular data, Random Forests and Gradient Boosted Trees are often stronger and faster than deep neural networks.',
                    [
                        'Trees split nodes to maximise purity (lowest Gini or entropy).',
                        'Random Forests reduce variance by averaging many diverse trees.',
                        'Gradient Boosting builds trees sequentially to reduce residual error.',
                    ],
                ),
                'objectives' => [
                    'Explain how decision trees choose split points using Gini impurity or entropy.',
                    'Compare bagging (Random Forests) with sequential boosting.',
                    'Control tree overfitting with max_depth and min_samples_leaf.',
                ],
                'key_takeaways' => [
                    'Deep single trees overfit easily; limit depth or ensemble them.',
                    'Random Forests reduce variance; Gradient Boosting reduces bias.',
                    'Tree models do not require feature scaling.',
                ],
                'cards' => $this->buildCards(
                    [
                        ['Why do Random Forests outperform a single deep decision tree?', 'Averaging many trees trained on random row/feature subsets cancels out individual overfitting and lowers variance.'],
                        ['How does Gradient Boosting differ from a Random Forest?', 'Gradient Boosting trains shallow trees sequentially, each correcting errors made by earlier trees, rather than training trees independently in parallel.'],
                        ['Do decision trees require standardising numeric features?', 'No — splits depend only on feature ordering, not scale.'],
                    ],
                    [
                        'front' => 'Which metric measures node impurity when choosing splits in a classification tree?',
                        'correct' => 'Gini impurity (or entropy)',
                        'distractors' => ['Cosine similarity', 'Learning rate'],
                        'explanation' => 'Classification trees pick the split that most reduces Gini impurity or information entropy.',
                    ],
                ),
            ],
            [
                'slug' => 'overfitting-and-bias-variance',
                'title' => 'Overfitting & Bias–Variance',
                'lesson_title' => 'Generalisation: Diagnosing Underfitting and Overfitting',
                'description' => 'Read train vs. validation curves and apply regularisation, dropout, and cross-validation.',
                'subject' => 'AI & Machine Learning',
                'category' => 'machine-learning',
                'estimated_minutes' => 30,
                'lesson_minutes' => 15,
                'content' => $this->buildLessonHtml(
                    'Memorisation is not intelligence',
                    'A model that scores 99% on training data and 62% on validation data has <strong>overfit</strong> — it memorised quirks of the training examples instead of learning the true signal.',
                    '/images/lessons/ai-ml/bias-variance-overfitting.svg',
                    'Comparison of Underfitting (High Bias) versus Overfitting (High Variance) symptoms and remedies',
                    'Comparing training error against validation error immediately tells you whether to add capacity or add regularisation.',
                    [
                        [
                            'heading' => 'Practical tools to fight overfitting',
                            'body' => 'Use <strong>k-fold cross-validation</strong> for reliable error estimates, add <strong>L1/L2 regularisation</strong> to penalise huge weights, use <strong>dropout</strong> in neural networks, and stop training early when validation loss stops improving.',
                        ],
                    ],
                    'Always plot both training loss and validation loss together — training loss alone hides overfitting.',
                    [
                        'High train + high val error = underfitting (high bias).',
                        'Low train + high val error = overfitting (high variance).',
                        'Regularisation, more data, and early stopping curb overfitting.',
                    ],
                ),
                'objectives' => [
                    'Diagnose underfitting vs. overfitting from train and validation errors.',
                    'Explain the bias–variance trade-off intuitively.',
                    'Select appropriate fixes such as regularisation, dropout, or more features.',
                ],
                'key_takeaways' => [
                    'Generalisation to unseen data is the only metric that counts.',
                    'L2 regularisation shrinks weights; L1 encourages sparsity.',
                    'Early stopping halts training before validation loss climbs.',
                ],
                'cards' => $this->buildCards(
                    [
                        ['What does 98% training accuracy with 65% validation accuracy indicate?', 'Overfitting (high variance): the model memorised training noise instead of generalising.'],
                        ['What does high error on BOTH training and validation data indicate?', 'Underfitting (high bias): the model is too simple or lacks informative features.'],
                        ['How does early stopping prevent overfitting?', 'It monitors validation loss each epoch and stops training once validation performance stops improving.'],
                    ],
                    [
                        'front' => 'Which technique directly reduces overfitting by penalising large model weights?',
                        'correct' => 'L1 / L2 regularisation',
                        'distractors' => ['Adding more polynomial features', 'Removing the validation split'],
                        'explanation' => 'Regularisation adds a weight-magnitude penalty to the loss function, keeping the model simpler.',
                    ],
                ),
            ],
            [
                'slug' => 'ml-evaluation-metrics',
                'title' => 'ML Evaluation Metrics',
                'lesson_title' => 'Precision, Recall, F1 Score, and ROC-AUC',
                'description' => 'Choose metrics that reflect real error costs, especially on imbalanced datasets.',
                'subject' => 'AI & Machine Learning',
                'category' => 'machine-learning',
                'estimated_minutes' => 30,
                'lesson_minutes' => 15,
                'content' => $this->buildLessonHtml(
                    'Why 99% accuracy can be useless',
                    'If only 1% of transactions are fraudulent, a dummy model that predicts "legitimate" every time achieves 99% accuracy while catching zero fraud. That is why imbalanced problems require confusion-matrix metrics.',
                    '/images/lessons/ai-ml/evaluation-metrics.svg',
                    'Four-card metric reference for Precision, Recall, F1 Score, and ROC-AUC',
                    'Pick Precision when false positives hurt most, Recall when false negatives hurt most, and F1 to balance both.',
                    [
                        [
                            'heading' => 'Reading the four outcomes',
                            'body' => 'Every binary prediction is a True Positive (TP), False Positive (FP), True Negative (TN), or False Negative (FN). Precision = <code>TP / (TP + FP)</code>; Recall = <code>TP / (TP + FN)</code>.',
                        ],
                    ],
                    'Never report accuracy alone on an imbalanced dataset — always pair it with Precision, Recall, and F1 or PR-AUC.',
                    [
                        'Accuracy misleads whenever one class is rare.',
                        'Precision measures how trustworthy positive predictions are.',
                        'Recall measures what fraction of real positives were caught.',
                    ],
                ),
                'objectives' => [
                    'Compute Precision, Recall, and F1 from a confusion matrix.',
                    'Explain why accuracy fails on imbalanced datasets.',
                    'Interpret ROC-AUC as threshold-independent ranking quality.',
                ],
                'key_takeaways' => [
                    'False negatives hurt Recall; false positives hurt Precision.',
                    'F1 is the harmonic mean of Precision and Recall.',
                    'ROC-AUC of 0.5 equals random guessing; 1.0 is perfect separation.',
                ],
                'cards' => $this->buildCards(
                    [
                        ['Why can 99% accuracy be misleading on a fraud detector?', 'If 99% of cases are non-fraud, predicting "not fraud" always gives 99% accuracy with 0% recall on actual fraud.'],
                        ['What is the formula for Precision?', 'TP / (TP + FP) — the share of positive predictions that are actually positive.'],
                        ['When is Recall more important than Precision?', 'When missing a positive case is very costly, such as medical screening or safety alerts.'],
                    ],
                    [
                        'front' => 'Which metric is the harmonic mean of Precision and Recall?',
                        'correct' => 'F1 score',
                        'distractors' => ['Accuracy', 'Mean Squared Error'],
                        'explanation' => 'F1 = 2·P·R / (P + R), penalising models where either Precision or Recall is very low.',
                    ],
                ),
            ],
            [
                'slug' => 'gradient-descent-and-optimization',
                'title' => 'Gradient Descent & Optimisation',
                'lesson_title' => 'How Models Learn: Loss Functions and Gradient Descent',
                'description' => 'Trace forward passes, loss gradients, learning rates, mini-batches, and Adam.',
                'subject' => 'AI & Machine Learning',
                'category' => 'machine-learning',
                'estimated_minutes' => 30,
                'lesson_minutes' => 15,
                'content' => $this->buildLessonHtml(
                    'Walking downhill on the loss surface',
                    'Training a model means finding weights that make the loss function as small as possible. The gradient points uphill (direction of steepest increase), so gradient descent steps in the opposite direction: <code>w ← w − η·∇L</code>.',
                    '/images/lessons/ai-ml/gradient-descent.svg',
                    'Four-step optimisation loop: Forward Pass, Loss Function, Gradient computation, and Weight Update',
                    'The learning rate η controls step size: too tiny crawls, too large overshoots and diverges.',
                    [
                        [
                            'heading' => 'Mini-batch SGD and Adam',
                            'body' => 'Computing gradients over millions of rows per step is too slow. <strong>Mini-batch SGD</strong> estimates the gradient on small batches (e.g. 32–256 examples), and optimisers like <strong>Adam</strong> adapt per-parameter step sizes using momentum.',
                        ],
                    ],
                    'If your training loss suddenly spikes to NaN, check for an overly high learning rate or unnormalised input features first.',
                    [
                        'Gradients point uphill; subtracting η·∇L moves downhill.',
                        'Mini-batch updates balance speed and gradient stability.',
                        'Adaptive optimisers like Adam converge faster with less manual tuning.',
                    ],
                ),
                'objectives' => [
                    'Explain the update rule w ← w − η·∇L intuitively.',
                    'Diagnose learning rates that are too small or too large.',
                    'Contrast batch, stochastic, and mini-batch gradient descent.',
                ],
                'key_takeaways' => [
                    'Loss measures prediction error; gradients show how to reduce it.',
                    'Learning rate is one of the most sensitive hyperparameters.',
                    'Mini-batch SGD + Adam is the standard workhorse for deep learning.',
                ],
                'cards' => $this->buildCards(
                    [
                        ['Why does gradient descent subtract the gradient rather than add it?', 'The gradient points in the direction of steepest increase, so subtracting it steps downhill to minimise loss.'],
                        ['What happens when the learning rate η is set too large?', 'Weight updates overshoot the minimum, causing loss to oscillate or diverge to infinity/NaN.'],
                        ['Why is mini-batch SGD preferred over full-batch gradient descent on large datasets?', 'It updates weights much faster per pass, fits in GPU memory, and adds slight noise that helps escape flat spots.'],
                    ],
                    [
                        'front' => 'In the update rule w ← w − η·∇L, what does η represent?',
                        'correct' => 'The learning rate',
                        'distractors' => ['The batch size', 'The number of epochs'],
                        'explanation' => 'η (eta) scales how large a step each parameter takes opposite the gradient.',
                    ],
                ),
            ],
            [
                'slug' => 'neural-networks-and-backpropagation',
                'title' => 'Neural Networks & Backprop',
                'lesson_title' => 'Neural Networks: Layers, Activations, and Backpropagation',
                'description' => 'Understand perceptrons, ReLU/GELU non-linearities, and chain-rule backpropagation.',
                'subject' => 'AI & Machine Learning',
                'category' => 'deep-learning-llms',
                'estimated_minutes' => 35,
                'lesson_minutes' => 15,
                'content' => $this->buildLessonHtml(
                    'Why non-linear activations matter',
                    'Each dense layer computes a linear mix <code>z = Wx + b</code> followed by a non-linear activation like <strong>ReLU</strong> (<code>max(0, z)</code>). Without non-linearity, stacking 100 linear layers would mathematically collapse into a single linear equation.',
                    '/images/lessons/ai-ml/neural-networks-backprop.svg',
                    'Neural network flow from Input Layer through Hidden Layers (Wx+b, ReLU), Output Layer, and Backpropagation',
                    'Forward passes compute predictions; backpropagation applies the calculus chain rule to assign credit to every weight.',
                    [
                        [
                            'heading' => 'Backpropagation in one sentence',
                            'body' => 'Backpropagation reuses intermediate derivatives from the output layer backwards to the input layer so gradients for millions of weights are computed in a single efficient pass.',
                        ],
                    ],
                    'Deep networks learn features automatically: early layers detect simple patterns, and deeper layers compose them into high-level concepts.',
                    [
                        'Non-linear activations (ReLU, GELU) give neural networks expressive power.',
                        'Backpropagation uses the chain rule to compute gradients efficiently.',
                        'Softmax turns raw output logits into class probabilities summing to 1.',
                    ],
                ),
                'objectives' => [
                    'Explain why neural networks require non-linear activation functions.',
                    'Describe the forward pass and backpropagation at a conceptual level.',
                    'Match output activations (sigmoid, softmax, linear) to task types.',
                ],
                'key_takeaways' => [
                    'Without non-linear activations, depth adds zero representational power.',
                    'Backpropagation propagates error gradients backwards via the chain rule.',
                    'Use sigmoid for binary classification and softmax for multi-class.',
                ],
                'cards' => $this->buildCards(
                    [
                        ['What would happen if a 10-layer neural network used no activation functions?', 'Multiplying linear transformations produces another single linear transformation, so the extra layers add no non-linear power.'],
                        ['What calculus rule powers backpropagation?', 'The chain rule, applied backwards from the loss to every weight.'],
                        ['What does the softmax function do on a multi-class output layer?', 'It converts raw scores (logits) into positive probabilities that sum to 1.'],
                    ],
                    [
                        'front' => 'Which activation function outputs max(0, z) and is a default choice in hidden layers?',
                        'correct' => 'ReLU',
                        'distractors' => ['Softmax', 'Mean Squared Error'],
                        'explanation' => 'ReLU (Rectified Linear Unit) zeroes negative inputs and passes positive values linearly, reducing vanishing gradients.',
                    ],
                ),
            ],
            [
                'slug' => 'cnns-and-computer-vision',
                'title' => 'CNNs & Computer Vision',
                'lesson_title' => 'Convolutional Neural Networks for Images',
                'description' => 'See how shared convolution kernels, feature maps, and pooling recognise visual patterns.',
                'subject' => 'AI & Machine Learning',
                'category' => 'deep-learning-llms',
                'estimated_minutes' => 30,
                'lesson_minutes' => 15,
                'content' => $this->buildLessonHtml(
                    'Why dense layers struggle on raw images',
                    'A single 512×512 RGB image has over 786,000 numbers. Connecting every pixel to a dense layer explodes parameter counts and ignores spatial locality. CNNs solve this by sliding tiny shared filters (like 3×3 kernels) across the image.',
                    '/images/lessons/ai-ml/cnns-vision.svg',
                    'Layered CNN pipeline: Input RGB Tensor, Convolution + ReLU, Pooling, and Classification Head',
                    'Weight sharing means an edge detector learned in one corner works anywhere else in the image.',
                    [
                        [
                            'heading' => 'Transfer learning',
                            'body' => 'Instead of training a vision model from scratch on 500 photos, fine-tune a pretrained backbone (like ResNet or ConvNeXt) that already understands edges, textures, and shapes.',
                        ],
                    ],
                    'For small image datasets, pretrained transfer learning + data augmentation almost always beats training from scratch.',
                    [
                        'Convolution kernels share weights across spatial locations.',
                        'Early layers capture edges; deeper layers capture object parts.',
                        'Transfer learning reuses pretrained visual features on new tasks.',
                    ],
                ),
                'objectives' => [
                    'Explain why weight sharing makes CNNs far more efficient than dense layers on images.',
                    'Describe what convolution filters and pooling layers produce.',
                    'Apply transfer learning when labelled image data is limited.',
                ],
                'key_takeaways' => [
                    'Shared kernels exploit spatial locality and translation equivariance.',
                    'Pooling downsamples feature maps to grow the receptive field.',
                    'Transfer learning dramatically cuts data and compute requirements.',
                ],
                'cards' => $this->buildCards(
                    [
                        ['Why do CNNs use small sliding filters instead of connecting every pixel to every neuron?', 'Weight sharing drastically reduces parameters and lets the same feature detector recognise a pattern anywhere in the image.'],
                        ['What is transfer learning in computer vision?', 'Starting from a model pretrained on a large image dataset and adapting its final layers to a new task.'],
                        ['What does a 2×2 max pooling layer do?', 'It downsamples spatial dimensions by keeping the strongest activation in each 2×2 window.'],
                    ],
                    [
                        'front' => 'Which property allows a CNN filter trained to spot a vertical edge to detect it anywhere in an image?',
                        'correct' => 'Weight sharing across spatial positions',
                        'distractors' => ['Flattening pixels into 1D', 'Increasing batch size'],
                        'explanation' => 'Sliding the same kernel weights over every region gives CNNs spatial efficiency and translation equivariance.',
                    ],
                ),
            ],
            [
                'slug' => 'transformers-and-self-attention',
                'title' => 'Transformers & Self-Attention',
                'lesson_title' => 'Transformers: Self-Attention, Q/K/V, and Parallelism',
                'description' => 'Understand why self-attention replaced RNNs and how Queries, Keys, and Values route context.',
                'subject' => 'AI & Machine Learning',
                'category' => 'deep-learning-llms',
                'estimated_minutes' => 35,
                'lesson_minutes' => 15,
                'content' => $this->buildLessonHtml(
                    'Every token attends to every other token',
                    'Older recurrent networks (RNNs) processed words one by one, struggling to remember long passages and blocking GPU parallelism. Transformers process the whole sequence in parallel using <strong>self-attention</strong>.',
                    '/images/lessons/ai-ml/transformers-attention.svg',
                    'Transformer block flow: Token + Positional Embedding, Q/K/V Projections, Multi-Head Attention, and Feed-Forward + Residual Norm',
                    'Query–Key dot products decide which tokens matter most; Value vectors carry the blended information forward.',
                    [
                        [
                            'heading' => 'Why positional encoding is required',
                            'body' => 'Pure attention treats tokens like an unordered set ("dog bites man" vs. "man bites dog"). Adding positional encodings (or RoPE) tells the model each token’s order.',
                        ],
                    ],
                    'Multi-head attention runs several attention heads in parallel so one head can track grammar while another tracks coreference.',
                    [
                        'Self-attention computes pairwise relevance via softmax(QKᵀ / √d)V.',
                        'Transformers parallelise across sequence tokens during training.',
                        'Positional encodings inject word order into attention.',
                    ],
                ),
                'objectives' => [
                    'Explain why Transformers scale better on GPUs than RNNs.',
                    'Describe the roles of Queries, Keys, Values, and multi-head attention.',
                    'Explain why positional encodings are necessary in Transformers.',
                ],
                'key_takeaways' => [
                    'Self-attention links distant words in a single step.',
                    'Positional information must be injected explicitly.',
                    'Standard attention memory/compute scales quadratically O(n²) with context length.',
                ],
                'cards' => $this->buildCards(
                    [
                        ['Why do Transformers need positional encodings?', 'Self-attention alone is permutation-invariant, so positional encodings supply word order.'],
                        ['What are the three vectors computed per token in self-attention?', 'Query (Q), Key (K), and Value (V).'],
                        ['How does standard self-attention cost scale with sequence length n?', 'Quadratically — O(n²), because every token attends to every other token.'],
                    ],
                    [
                        'front' => 'Why do Transformers train much faster on modern GPUs than traditional RNNs?',
                        'correct' => 'They process all tokens in a sequence in parallel instead of step by step',
                        'distractors' => ['They have no matrix multiplications', 'They ignore word order completely'],
                        'explanation' => 'Removing sequential recurrence lets GPUs parallelise across the entire sequence length.',
                    ],
                ),
            ],
            [
                'slug' => 'llms-tokens-and-embeddings',
                'title' => 'LLMs, Tokens & Embeddings',
                'lesson_title' => 'How Large Language Models Work: Tokens, Embeddings, and Decoding',
                'description' => 'Demystify subword tokenisation, vector embeddings, context windows, and temperature.',
                'subject' => 'AI & Machine Learning',
                'category' => 'deep-learning-llms',
                'estimated_minutes' => 30,
                'lesson_minutes' => 15,
                'content' => $this->buildLessonHtml(
                    'Next-token prediction at scale',
                    'An LLM does not read characters or whole English words directly — a <strong>tokeniser</strong> breaks text into common subword pieces (roughly ¾ of a word per token), maps each ID to a dense embedding vector, and predicts a probability distribution over the next token.',
                    '/images/lessons/ai-ml/llms-tokens-embeddings.svg',
                    'LLM flow: Subword Tokeniser, Dense Embeddings, Next-Token Probability Distribution, and Temperature/Top-p Decoding',
                    'Embeddings place semantically similar ideas close together in vector space; decoding settings control randomness.',
                    [
                        [
                            'heading' => 'Temperature and hallucinations',
                            'body' => 'Lowering <strong>temperature</strong> sharpens the top probabilities for consistent, factual answers. Because LLMs predict plausible continuations rather than consulting a verified database, they can still hallucinate facts unless grounded with tools or retrieval.',
                        ],
                    ],
                    'Context window limits include BOTH your input prompt (plus system instructions and retrieved docs) AND the model’s generated output.',
                    [
                        'LLMs operate on subword tokens, not raw characters.',
                        'Embeddings encode semantic similarity as vector distance.',
                        'Temperature controls output determinism vs. creativity.',
                    ],
                ),
                'objectives' => [
                    'Explain subword tokenisation and context window budgets.',
                    'Describe how embeddings represent semantic meaning as vectors.',
                    'Explain how temperature affects sampling and why LLMs can hallucinate.',
                ],
                'key_takeaways' => [
                    'Token count drives both context limits and API cost.',
                    'Cosine similarity on embeddings powers semantic search.',
                    'Use low temperature and external grounding for factual tasks.',
                ],
                'cards' => $this->buildCards(
                    [
                        ['What is a token in a Large Language Model?', 'A subword unit (word, word piece, or punctuation) produced by the tokeniser that maps to an integer ID.'],
                        ['How does lowering temperature (e.g. from 1.0 to 0.1) affect LLM output?', 'It makes sampling more deterministic and focused on the highest-probability tokens.'],
                        ['What do text embeddings allow software to measure?', 'Semantic similarity between texts by comparing the distance or cosine similarity of their vectors.'],
                    ],
                    [
                        'front' => 'What core task are autoregressive LLMs trained to perform?',
                        'correct' => 'Predict the probability distribution of the next token',
                        'distractors' => ['Execute SQL queries natively', 'Store exact verbatim web pages in RAM'],
                        'explanation' => 'Autoregressive LLMs generate text one token at a time by sampling from predicted next-token probabilities.',
                    ],
                ),
            ],
            [
                'slug' => 'rag-and-prompt-engineering',
                'title' => 'RAG & Prompt Engineering',
                'lesson_title' => 'Grounding LLMs with RAG and Structured Prompts',
                'description' => 'Combine vector search, chunking, citations, and clear system prompts to build reliable AI apps.',
                'subject' => 'AI & Machine Learning',
                'category' => 'deep-learning-llms',
                'estimated_minutes' => 35,
                'lesson_minutes' => 15,
                'content' => $this->buildLessonHtml(
                    'Giving an LLM an open-book reference',
                    'Fine-tuning bakes style into weights, but it is expensive and goes stale quickly. <strong>Retrieval-Augmented Generation (RAG)</strong> searches your live documents at query time and injects the most relevant excerpts into the prompt so the model answers from verified context.',
                    '/images/lessons/ai-ml/rag-prompt-engineering.svg',
                    'Four-step RAG pipeline: Chunk & Embed, Retrieve Top-K, Augment Prompt, and Grounded Reply with Citations',
                    'Good chunking, clean retrieval, and explicit refusal rules ("say I don’t know if not in context") make RAG trustworthy.',
                    [
                        [
                            'heading' => 'Prompt engineering essentials',
                            'body' => 'Specify the role, concrete constraints, output schema (JSON/Markdown), and 1–2 few-shot examples. Separate untrusted user input from system instructions to defend against prompt injection.',
                        ],
                    ],
                    'When a RAG answer is wrong, inspect the retrieved chunks first — 80% of RAG failures are retrieval failures, not LLM failures.',
                    [
                        'RAG grounds LLM answers in fresh, private documents without retraining.',
                        'Chunk size and retrieval quality directly determine answer accuracy.',
                        'Structured prompts with explicit schemas and refusal rules cut hallucinations.',
                    ],
                ),
                'objectives' => [
                    'Trace the indexing and query-time steps of a RAG pipeline.',
                    'Decide when to use RAG vs. fine-tuning.',
                    'Write structured prompts that enforce citations and handle missing context.',
                ],
                'key_takeaways' => [
                    'RAG is ideal for changing knowledge bases and source citations.',
                    'Debug retrieval quality before blaming the generator model.',
                    'Treat user-supplied text as untrusted data to mitigate prompt injection.',
                ],
                'cards' => $this->buildCards(
                    [
                        ['Why is RAG usually preferred over fine-tuning for frequently updated company/school docs?', 'RAG updates immediately when documents change, cites exact sources, and avoids costly retraining.'],
                        ['What is the first thing to check when a RAG chatbot gives an inaccurate answer?', 'Whether the retriever actually fetched the relevant document chunks in the top-K results.'],
                        ['What is prompt injection?', 'When untrusted user or document text tricks an LLM into ignoring its system instructions.'],
                    ],
                    [
                        'front' => 'In a RAG pipeline, what happens right after embedding the user’s question?',
                        'correct' => 'Similarity search retrieves the top-K relevant document chunks',
                        'distractors' => ['Model weights are retrained from scratch', 'All documents are deleted from storage'],
                        'explanation' => 'The query embedding is matched against stored chunk embeddings to retrieve relevant context for the prompt.',
                    ],
                ),
            ],
        ];
    }
}
