import { get, put } from '@/App/Services/Api/query';

const getWordsLearningWrite = () => get('/word/learning-write');
const getWordsTestYourself = () => get('/word/test-yourself');
const setExerciseDictionary = (source) => put('/word/exercise-dictionary', { source });

export default {
  getWordsLearningWrite,
  getWordsTestYourself,
  setExerciseDictionary,
};
