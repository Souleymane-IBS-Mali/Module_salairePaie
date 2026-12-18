let questions = [];
let indexQuestion = 0;
let score = 0;

function chargerQuiz(theme) {

    fetch("questions.json")
        .then(response => response.json())
        .then(data => {

            questions = data[theme];
            indexQuestion = 0;
            score = 0;

            afficherQuestion();
        });
}

function afficherQuestion() {

    const quiz = document.getElementById("quiz");

    if (indexQuestion >= questions.length) {

        quiz.innerHTML = `
            <h2>Quiz terminé</h2>
            <p>Score : ${score}/${questions.length}</p>
        `;
        return;
    }

    const q = questions[indexQuestion];

    let html = `
        <h3>${q.question}</h3>
    `;

    q.reponses.forEach(rep => {
        html += `
            <button onclick="verifierReponse('${rep}')">
                ${rep}
            </button><br><br>
        `;
    });

    quiz.innerHTML = html;
}

function verifierReponse(reponse) {

    if (reponse === questions[indexQuestion].correcte) {
        score++;
    }

    indexQuestion++;
    afficherQuestion();
}